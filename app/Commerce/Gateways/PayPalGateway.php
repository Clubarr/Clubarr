<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\Capabilities;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\Data\ConnectionResult;
use App\Commerce\Gateways\Data\DisputeSnapshot;
use App\Commerce\Gateways\Data\EvidenceRequest;
use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\Data\RefundSnapshot;
use App\Commerce\Gateways\Data\SubscriptionPayment;
use App\Commerce\Gateways\Data\SubscriptionRequest;
use App\Commerce\Gateways\Data\SubscriptionSnapshot;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\Data\VerifiedEvent;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Currencies;
use App\Commerce\Support\Money;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * PayPal adapter (revision 4 §2, O1: official HTTPS endpoints through Laravel's Http client, no SDK).
 * Sandbox host only, so no real money moves. Orders v2 with intent CAPTURE: the buyer approves at PayPal,
 * then the server captures (idempotent PayPal-Request-Id). Webhooks are verified by PayPal's postback.
 */
final class PayPalGateway implements DisputeActionsGateway, DisputeGateway, Gateway, SubscriptionGateway
{
    private const API = 'https://api-m.sandbox.paypal.com';

    /** PayPal currencies Clubarr supports with decimals (HUF, JPY and TWD need whole units at PayPal; JPY is whole anyway). */
    private const CURRENCIES = ['AUD', 'BRL', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'ILS', 'JPY', 'MXN', 'NOK', 'NZD', 'PHP', 'PLN', 'SEK', 'SGD', 'THB', 'USD'];

    public function key(): string
    {
        return 'paypal';
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(oneTime: true, subscriptions: true, partialRefund: true, customerPortal: false, taxCalculation: false);
    }

    public function testConnection(GatewayAccount $account): ConnectionResult
    {
        try {
            $this->token($account, fresh: true);
        } catch (RuntimeException $e) {
            return new ConnectionResult(false, null, 'sandbox', $e->getMessage());
        }

        if (config('clubarr.commerce_paypal_merchant_probe')) {
            try {
                $merchant = $this->probeMerchant($account);
            } catch (RuntimeException) {
                return new ConnectionResult(false, null, 'sandbox', __('PayPal sandbox merchant could not be verified.'));
            }

            return new ConnectionResult(true, $merchant, 'sandbox', __('PayPal sandbox merchant verified without payment.'));
        }

        return new ConnectionResult(true, null, 'sandbox', __('PayPal sandbox reachable. No money moves.'));
    }

    /** Explicit admin-only connection test: create an unapproved sandbox order, then read the actual payee. */
    private function probeMerchant(GatewayAccount $account): string
    {
        if ($account->environment !== 'sandbox') {
            throw new RuntimeException('Sandbox only.');
        }
        $reference = 'merchant-probe:'.Str::ulid();
        $amount = Money::of(100, 'USD');
        $created = $this->json($this->api($account)->withHeaders(['PayPal-Request-Id' => $reference])->post('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [['reference_id' => $reference, 'amount' => ['currency_code' => $amount->currency, 'value' => $amount->decimal()]]],
        ]), 'create a merchant probe');
        $id = $created['id'] ?? null;
        if (! is_string($id) || ! preg_match('/^[A-Z0-9]{1,36}$/D', $id)) {
            throw new RuntimeException('Invalid PayPal probe reference.');
        }
        $details = $this->json($this->api($account)->get('/v2/checkout/orders/'.rawurlencode($id)), 'read the merchant probe');
        $unit = $details['purchase_units'][0] ?? [];
        $merchant = $unit['payee']['merchant_id'] ?? null;
        if (($details['id'] ?? null) !== $id || ! in_array($details['status'] ?? null, ['CREATED', 'PAYER_ACTION_REQUIRED'], true)
            || count($details['purchase_units'] ?? []) !== 1 || ($unit['reference_id'] ?? null) !== $reference
            || ($unit['amount']['currency_code'] ?? null) !== 'USD' || ($unit['amount']['value'] ?? null) !== '1.00'
            || ! is_string($merchant) || ! preg_match('/^[A-Z0-9]{1,64}$/D', $merchant)
            || ($account->merchant_ref !== null && $account->merchant_ref !== $merchant)) {
            throw new RuntimeException('PayPal merchant identity was not verified.');
        }

        return $merchant;
    }

    public function createCheckout(GatewayAccount $account, CheckoutRequest $request): CheckoutStart
    {
        $response = $this->api($account)->withHeaders(['PayPal-Request-Id' => $request->idempotencyKey])->post('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $request->orderReference, 'custom_id' => $request->orderReference, 'description' => mb_substr($request->description, 0, 127),
                'amount' => ['currency_code' => $request->total->currency, 'value' => $request->total->decimal()],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => $request->returnUrl, 'cancel_url' => $request->cancelUrl, 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING',
            ]]],
        ]);
        $order = $this->json($response, 'create the PayPal order');
        $approve = null;
        foreach ((array) ($order['links'] ?? []) as $link) {
            if (is_array($link) && in_array($link['rel'] ?? '', ['payer-action', 'approve'], true)) {
                $approve = $link['href'] ?? null;
                break;
            }
        }
        if (! is_string($approve) || ! str_starts_with($approve, 'https://www.sandbox.paypal.com/')) {
            throw new RuntimeException('PayPal returned no sandbox approval link.');
        }

        return new CheckoutStart($approve, (string) $order['id']);
    }

    public function verifyWebhook(GatewayAccount $account, Request $request): VerifiedEvent
    {
        $event = json_decode($request->getContent(), true);
        $headers = [];
        foreach (['transmission_id', 'transmission_time', 'transmission_sig', 'cert_url', 'auth_algo'] as $field) {
            $headers[$field] = (string) $request->header('PAYPAL-'.str_replace('_', '-', strtoupper($field)), '');
        }
        $webhookId = (string) ($account->credentials['webhook_id'] ?? '');
        if (! is_array($event) || ! is_string($event['id'] ?? null) || in_array('', $headers, true) || $webhookId === '') {
            throw new InvalidWebhook('Missing PayPal webhook headers or event.');
        }
        // After a rotation, an event registered under the previous webhook id keeps verifying for 24 hours.
        $verified = false;
        foreach (array_filter([$webhookId, $account->previousWebhookSecret()]) as $id) {
            try {
                $result = $this->json($this->api($account)->post('/v1/notifications/verify-webhook-signature', $headers + ['webhook_id' => $id, 'webhook_event' => $event]), 'verify the webhook');
            } catch (RuntimeException) {
                throw new InvalidWebhook('PayPal could not verify the webhook.'); // fail closed when PayPal cannot answer
            }
            if (($result['verification_status'] ?? null) === 'SUCCESS') {
                $verified = true;
                break;
            }
        }
        if (! $verified) {
            throw new InvalidWebhook('PayPal rejected the webhook signature.');
        }

        return new VerifiedEvent(mb_substr($event['id'], 0, 190), mb_substr((string) ($event['event_type'] ?? ''), 0, 100), $event);
    }

    /**
     * The order's authoritative state. An order the buyer approved is captured here (idempotently), since
     * capturing is what completes the payment the buyer agreed to; a decline then reports "failed".
     */
    public function fetchPayment(GatewayAccount $account, string $providerRef): PaymentSnapshot
    {
        $ref = rawurlencode($providerRef);
        $order = $this->json($this->api($account)->get("/v2/checkout/orders/{$ref}"), 'read the PayPal order');
        $this->assertPinnedPayee($account, $order);
        $local = Order::query()->where('gateway_account_id', $account->id)->where('checkout_ref', $providerRef)->first();
        if ($local !== null && isset($local->snapshot['hosted_sandbox'])) {
            $this->assertHostedIdentity($account, $local, $order);
        }
        if (($order['status'] ?? '') === 'APPROVED' && $this->mayCapture($local, $providerRef, $order)) {
            $order = $this->json($this->api($account)->withHeaders(['PayPal-Request-Id' => 'capture:'.$providerRef, 'Prefer' => 'return=representation'])
                ->withBody('{}', 'application/json')->post("/v2/checkout/orders/{$ref}/capture"), 'capture the PayPal order');
            // A capture response may be minimal. Read the actual order instead of inferring payee identity.
            if ($account->merchant_ref !== null && ! isset($order['purchase_units'][0]['payee']['merchant_id'])) {
                $order = $this->json($this->api($account)->get("/v2/checkout/orders/{$ref}"), 'read the captured PayPal order');
            }
            $this->assertPinnedPayee($account, $order);
            if ($local !== null && isset($local->snapshot['hosted_sandbox'])) {
                $this->assertHostedIdentity($account, $local, $order);
            }
        }
        $unit = $order['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? null;
        $amount = $capture['amount'] ?? $unit['amount'] ?? ['currency_code' => 'XXX', 'value' => '0'];
        $status = match (true) {
            $capture !== null && $capture['status'] === 'COMPLETED' => 'succeeded',
            $capture !== null && in_array($capture['status'], ['DECLINED', 'FAILED'], true) => 'failed',
            ($order['status'] ?? '') === 'VOIDED' => 'canceled',
            default => 'pending',
        };

        $paypalFee = $capture['seller_receivable_breakdown']['paypal_fee'] ?? null; // PayPal's own fee on the capture; never inferred
        $fee = $status === 'succeeded' && is_array($paypalFee) && isset($paypalFee['value'], $paypalFee['currency_code'])
            ? Money::fromDecimal((string) $paypalFee['value'], (string) $paypalFee['currency_code']) : null;

        $refs = $status === 'succeeded' && is_string($capture['id'] ?? null) ? [new TransactionRef('paypal_capture', $capture['id'])] : [];

        return new PaymentSnapshot($providerRef, $status, Money::fromDecimal((string) $amount['value'], (string) $amount['currency_code']),
            $unit['reference_id'] ?? null, $unit['payee']['merchant_id'] ?? null, 'sandbox', $fee, $refs);
    }

    /** @param array<string, mixed> $remote */
    private function assertPinnedPayee(GatewayAccount $account, array $remote): void
    {
        if ($account->merchant_ref !== null && ($remote['purchase_units'][0]['payee']['merchant_id'] ?? null) !== $account->merchant_ref) {
            throw new RuntimeException('PayPal payee does not match the pinned merchant.');
        }
    }

    /** @param array<string, mixed> $remote */
    private function mayCapture(?Order $local, string $providerRef, array $remote): bool
    {
        if ($local === null) {
            return true; // Isolated provider diagnostics also use this adapter, without a Clubarr order.
        }
        $unit = $remote['purchase_units'][0] ?? [];
        $amount = $unit['amount'] ?? [];
        if (($remote['id'] ?? null) !== $providerRef || count($remote['purchase_units'] ?? []) !== 1
            || ($unit['reference_id'] ?? null) !== $local->public_id
            || ! isset($amount['value'], $amount['currency_code'])
            || ! Money::fromDecimal((string) $amount['value'], (string) $amount['currency_code'])->equals($local->totalMoney())) {
            throw new RuntimeException('PayPal order does not match the local checkout.');
        }

        return in_array($local->status, ['pending', 'requires_action'], true)
            && ! $local->legal_hold && $local->expires_at !== null && $local->expires_at->isFuture();
    }

    /** Read-only check of the actual order against the immutable merchant pin, before redirect or capture. */
    public function assertHostedOrder(GatewayAccount $account, Order $order): void
    {
        if ($order->checkout_ref === null) {
            throw new RuntimeException('Missing PayPal hosted order reference.');
        }
        $remote = $this->json($this->api($account)->get('/v2/checkout/orders/'.rawurlencode($order->checkout_ref)), 'read the hosted PayPal order');
        $this->assertHostedIdentity($account, $order, $remote);
    }

    /** @param array<string, mixed> $remote */
    private function assertHostedIdentity(GatewayAccount $account, Order $order, array $remote): void
    {
        $pin = $order->snapshot['hosted_sandbox'] ?? null;
        $unit = $remote['purchase_units'][0] ?? [];
        $amount = $unit['amount'] ?? [];
        if ($account->gateway !== 'paypal' || $account->environment !== 'sandbox' || ! is_array($pin)
            || ($pin['gateway'] ?? null) !== 'paypal' || ($pin['account'] ?? null) !== $account->public_id
            || ! is_string($pin['merchant'] ?? null) || $pin['merchant'] === '' || $account->merchant_ref !== $pin['merchant']
            || ($unit['payee']['merchant_id'] ?? null) !== $pin['merchant']
            || ($remote['id'] ?? null) !== $order->checkout_ref || count($remote['purchase_units'] ?? []) !== 1
            || ($unit['reference_id'] ?? null) !== $order->public_id || ! isset($amount['value'], $amount['currency_code'])
            || ! Money::fromDecimal((string) $amount['value'], (string) $amount['currency_code'])->equals($order->totalMoney())
            || count($unit['payments']['captures'] ?? []) > 1) {
            throw new RuntimeException('PayPal hosted order identity does not match.');
        }
    }

    /** Accepting the claim (the buyer is refunded by PayPal). PayPal-Request-Id makes a retry of the same key safe. */
    public function acceptDispute(GatewayAccount $account, string $providerDisputeRef, string $idempotencyKey): DisputeSnapshot
    {
        $this->assertActionable($this->fetchDispute($account, $providerDisputeRef));
        $response = $this->api($account)->withHeaders(['PayPal-Request-Id' => $idempotencyKey])
            ->post('/v1/customer/disputes/'.rawurlencode($providerDisputeRef).'/accept-claim', ['note' => 'Accepted by the merchant.']);
        if (! $response->successful()) {
            throw new RuntimeException("PayPal did not confirm accepting the claim (HTTP {$response->status()}); fetch the dispute before doing anything else.");
        }

        return $this->fetchDispute($account, $providerDisputeRef);
    }

    /** Text evidence only (no files yet), sent as the multipart "input" part PayPal expects. */
    public function submitEvidence(GatewayAccount $account, string $providerDisputeRef, EvidenceRequest $evidence, string $idempotencyKey): DisputeSnapshot
    {
        $this->assertActionable($this->fetchDispute($account, $providerDisputeRef));
        $notes = implode("\n\n", array_filter([$evidence->productDescription, $evidence->customerCommunication, $evidence->accessActivityLog, $evidence->explanation]));
        $input = json_encode(['evidences' => [['evidence_type' => 'OTHER', 'notes' => mb_substr($notes, 0, 2000)]]], JSON_THROW_ON_ERROR);
        $response = $this->api($account)->withHeaders(['PayPal-Request-Id' => $idempotencyKey])->asMultipart()
            ->post('/v1/customer/disputes/'.rawurlencode($providerDisputeRef).'/provide-evidence', [['name' => 'input', 'contents' => $input, 'headers' => ['Content-Type' => 'application/json']]]);
        if (! $response->successful()) {
            throw new RuntimeException("PayPal did not confirm the evidence (HTTP {$response->status()}); fetch the dispute before doing anything else.");
        }

        return $this->fetchDispute($account, $providerDisputeRef);
    }

    private function assertActionable(DisputeSnapshot $dispute): void
    {
        if ($dispute->status !== 'needs_response' || ($dispute->responseDueAt !== null && $dispute->responseDueAt->isPast())) {
            throw new RuntimeException('This dispute cannot be answered now (not awaiting a response or past its deadline).');
        }
    }

    /** PayPal Customer Disputes v1, fresh (Clubarr-dev #46). Unknown states or outcomes become "unknown" (review). */
    public function fetchDispute(GatewayAccount $account, string $providerDisputeRef): DisputeSnapshot
    {
        $d = $this->json($this->api($account)->get('/v1/customer/disputes/'.rawurlencode($providerDisputeRef)), 'read the PayPal dispute');
        $status = match ((string) ($d['status'] ?? '')) {
            'OPEN', 'WAITING_FOR_SELLER_RESPONSE' => 'needs_response',
            'UNDER_REVIEW', 'WAITING_FOR_BUYER_RESPONSE' => 'under_review',
            'RESOLVED' => match ((string) ($d['dispute_outcome']['outcome_code'] ?? '')) {
                'RESOLVED_SELLER_FAVOUR' => 'won', 'RESOLVED_BUYER_FAVOUR' => 'lost', 'CANCELED_BY_BUYER' => 'closed', default => 'unknown',
            },
            default => 'unknown',
        };
        $refs = [];
        foreach ((array) ($d['disputed_transactions'] ?? []) as $tx) {
            if (is_array($tx) && is_string($tx['seller_transaction_id'] ?? null) && $tx['seller_transaction_id'] !== '') {
                $refs[] = new TransactionRef('paypal_capture', $tx['seller_transaction_id']);
            }
        }
        $amount = $d['dispute_amount'] ?? ['currency_code' => 'XXX', 'value' => '0'];

        return new DisputeSnapshot((string) ($d['dispute_id'] ?? $providerDisputeRef), $status, Money::fromDecimal((string) $amount['value'], (string) $amount['currency_code']),
            isset($d['reason']) ? (string) $d['reason'] : null, isset($d['seller_response_due_date']) ? Carbon::parse($d['seller_response_due_date']) : null,
            isset($d['update_time']) ? Carbon::parse($d['update_time']) : null, $refs, null, 'sandbox');
    }

    public function refund(GatewayAccount $account, string $providerPaymentRef, Money $amount, string $idempotencyKey): RefundSnapshot
    {
        $order = $this->json($this->api($account)->get('/v2/checkout/orders/'.rawurlencode($providerPaymentRef)), 'read the PayPal order');
        $captureId = $order['purchase_units'][0]['payments']['captures'][0]['id'] ?? null;
        if (! is_string($captureId)) {
            throw new RuntimeException('This PayPal order has no capture to refund.');
        }
        $refund = $this->json($this->api($account)->withHeaders(['PayPal-Request-Id' => $idempotencyKey])
            ->post('/v2/payments/captures/'.rawurlencode($captureId).'/refund', ['amount' => ['value' => $amount->decimal(), 'currency_code' => $amount->currency]]), 'refund the capture');

        return new RefundSnapshot((string) $refund['id'], $refund['status'] === 'COMPLETED' ? 'succeeded' : strtolower((string) $refund['status']),
            Money::fromDecimal((string) $refund['amount']['value'], (string) $refund['amount']['currency_code']));
    }

    public function createSubscription(GatewayAccount $account, SubscriptionRequest $request): CheckoutStart
    {
        $plan = $this->planFor($account, $request);
        $sub = $this->json($this->api($account)->withHeaders(['PayPal-Request-Id' => $request->idempotencyKey])->post('/v1/billing/subscriptions', [
            'plan_id' => $plan, 'custom_id' => $request->orderReference,
            'application_context' => ['return_url' => $request->returnUrl, 'cancel_url' => $request->cancelUrl, 'user_action' => 'SUBSCRIBE_NOW', 'shipping_preference' => 'NO_SHIPPING'],
        ]), 'create the PayPal subscription');
        $approve = null;
        foreach ((array) ($sub['links'] ?? []) as $link) {
            if (is_array($link) && ($link['rel'] ?? '') === 'approve') {
                $approve = $link['href'] ?? null;
            }
        }
        if (! is_string($approve) || ! str_starts_with($approve, 'https://www.sandbox.paypal.com/')) {
            throw new RuntimeException('PayPal returned no sandbox approval link.');
        }

        return new CheckoutStart($approve, (string) $sub['id']);
    }

    /**
     * PayPal has no "cancel at period end": a cancellation stops future billing at once. The period already
     * paid for is reported as active with cancel at period end until it ends, so paid access is never cut.
     */
    public function fetchSubscription(GatewayAccount $account, string $providerRef): SubscriptionSnapshot
    {
        $sub = $this->json($this->api($account)->get('/v1/billing/subscriptions/'.rawurlencode($providerRef)), 'read the PayPal subscription');
        $billing = $sub['billing_info'] ?? [];
        $last = $billing['last_payment'] ?? null;
        $start = isset($last['time']) ? Carbon::parse($last['time']) : null;
        $end = isset($billing['next_billing_time']) ? Carbon::parse($billing['next_billing_time']) : null;
        $owing = (float) ($billing['outstanding_balance']['value'] ?? 0) > 0 || (int) ($billing['failed_payments_count'] ?? 0) > 0;
        $paidPeriodRunning = $end !== null && $end->isFuture();
        [$status, $cancelAtEnd] = match ((string) ($sub['status'] ?? '')) {
            'ACTIVE' => [$owing ? 'past_due' : 'active', false],
            'SUSPENDED' => ['suspended', false],
            'EXPIRED' => ['expired', false],
            'CANCELLED' => $paidPeriodRunning ? ['active', true] : ['canceled', false],
            default => ['pending', false],
        };
        $payment = $last !== null && $start !== null && $end !== null && $end->greaterThan($start)
            ? new SubscriptionPayment($providerRef.':'.$start->getTimestamp(), Money::fromDecimal((string) $last['amount']['value'], (string) $last['amount']['currency_code']), $start, $end, true, false)
            : null;

        return new SubscriptionSnapshot($providerRef, $status, $start, $end, $cancelAtEnd, null, $sub['custom_id'] ?? null, 'sandbox', $payment);
    }

    public function cancelSubscription(GatewayAccount $account, string $providerRef, bool $atPeriodEnd): SubscriptionSnapshot
    {
        $response = $this->api($account)->post('/v1/billing/subscriptions/'.rawurlencode($providerRef).'/cancel', ['reason' => 'Canceled by the member']);
        if (! $response->successful()) {
            throw new RuntimeException("PayPal could not cancel the subscription (HTTP {$response->status()}).");
        }

        return $this->fetchSubscription($account, $providerRef);
    }

    /** One PayPal product and plan per Clubarr price and account, reused afterwards (commerce_price_gateway_refs). */
    private function planFor(GatewayAccount $account, SubscriptionRequest $request): string
    {
        // The plan fixes what PayPal charges, so it is reused only for exactly the same terms as this order.
        $terms = hash('sha256', implode('|', [$request->amount->minor, $request->amount->currency, $request->interval, $request->intervalCount, $request->trialDays]));
        $existing = $request->priceId === null ? null
            : DB::table('commerce_price_gateway_refs')->where('price_id', $request->priceId)->where('gateway_account_id', $account->id)
                ->where('terms_hash', $terms)->value('provider_price_ref');
        if (is_string($existing)) {
            return $existing;
        }
        $product = $this->json($this->api($account)->post('/v1/catalogs/products', ['name' => mb_substr($request->description, 0, 127), 'type' => 'SERVICE']), 'create the PayPal product');
        $regular = ['frequency' => ['interval_unit' => strtoupper($request->interval), 'interval_count' => $request->intervalCount], 'tenure_type' => 'REGULAR', 'total_cycles' => 0,
            'pricing_scheme' => ['fixed_price' => ['value' => $request->amount->decimal(), 'currency_code' => $request->amount->currency]]];
        $cycles = $request->trialDays > 0
            ? [['frequency' => ['interval_unit' => 'DAY', 'interval_count' => $request->trialDays], 'tenure_type' => 'TRIAL', 'sequence' => 1, 'total_cycles' => 1], $regular + ['sequence' => 2]]
            : [$regular + ['sequence' => 1]];
        $plan = $this->json($this->api($account)->post('/v1/billing/plans', [
            'product_id' => $product['id'], 'name' => mb_substr($request->description, 0, 127), 'billing_cycles' => $cycles,
            // No automatic charge retries: one failure suspends, and Clubarr's recovery decides (revision 4 §5.4).
            'payment_preferences' => ['auto_bill_outstanding' => false, 'payment_failure_threshold' => 1, 'setup_fee_failure_action' => 'CANCEL'],
        ]), 'create the PayPal plan');
        if ($request->priceId !== null) {
            DB::table('commerce_price_gateway_refs')->insertOrIgnore(['price_id' => $request->priceId, 'gateway_account_id' => $account->id,
                'provider_product_ref' => $product['id'], 'provider_price_ref' => $plan['id'], 'terms_hash' => $terms, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return (string) $plan['id'];
    }

    public function documentedCurrencies(): array
    {
        return array_values(array_map(fn (string $c) => ['currency' => $c, 'exponent' => Currencies::exponent($c), 'min_amount_minor' => 1, 'one_time' => true, 'subscriptions' => false],
            array_filter(self::CURRENCIES, fn (string $c) => Currencies::supported($c))));
    }

    private function api(GatewayAccount $account): PendingRequest
    {
        return Http::baseUrl(self::API)->acceptJson()->asJson()->timeout(20)->withToken($this->token($account));
    }

    private function token(GatewayAccount $account, bool $fresh = false): string
    {
        $id = (string) ($account->credentials['client_id'] ?? '');
        $secret = (string) ($account->credentials['client_secret'] ?? '');
        if ($id === '' || $secret === '') {
            throw new RuntimeException(__('PayPal client id and secret are missing.'));
        }
        $key = 'commerce:paypal:token:'.$account->id.':'.hash('sha256', $id.$secret);
        if ($fresh) {
            Cache::forget($key);
        }
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached;
        }
        $response = Http::baseUrl(self::API)->acceptJson()->asForm()->timeout(20)->withBasicAuth($id, $secret)->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new RuntimeException(__('PayPal did not accept the client id and secret.'));
        }
        $token = (string) $response->json('access_token');
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    /** @return array<string, mixed> */
    private function json(Response $response, string $action): array
    {
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException("PayPal could not {$action} (HTTP {$response->status()}).");
        }

        return $response->json();
    }
}
