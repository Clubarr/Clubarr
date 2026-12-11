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
use App\Commerce\Support\Currencies;
use App\Commerce\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use RuntimeException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Util\ApiVersion;
use Stripe\Webhook;
use Throwable;
use UnexpectedValueException;

/**
 * Stripe adapter (revision 4 §2, §3.1; C2: official SDK). Test-mode keys only: a live key is refused
 * here and at input, so no real money can move. One-time Checkout Sessions; subscriptions arrive with F5.
 */
final class StripeGateway implements CustomerPortalGateway, DisputeActionsGateway, DisputeGateway, Gateway, SubscriptionGateway
{
    /** Stripe's own signature tolerance (5 minutes). */
    private const TOLERANCE_SECONDS = 300;

    /** Minimum charge per currency in minor units (docs.stripe.com/currencies, about 0.50 USD). */
    private const MINIMUMS = [
        'AUD' => 50, 'BRL' => 50, 'CAD' => 50, 'CHF' => 50, 'CZK' => 1_500, 'DKK' => 250, 'EUR' => 50, 'GBP' => 30, 'HKD' => 400,
        'HUF' => 17_500, 'JPY' => 50, 'MXN' => 1_000, 'NOK' => 300, 'NZD' => 50, 'PLN' => 200, 'SEK' => 300, 'SGD' => 50, 'THB' => 1_000, 'USD' => 50,
    ];

    public function key(): string
    {
        return 'stripe';
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(oneTime: true, subscriptions: true, partialRefund: true, customerPortal: true, taxCalculation: false);
    }

    public function testConnection(GatewayAccount $account): ConnectionResult
    {
        try {
            $remote = $this->client($account)->accounts->retrieve();
        } catch (ApiErrorException $e) {
            return new ConnectionResult(false, null, 'sandbox', __('Stripe did not accept the key: :reason', ['reason' => $e->getMessage()]));
        }

        return new ConnectionResult(true, (string) $remote->id, 'sandbox', __('Stripe test mode reachable. No money moves.'));
    }

    public function createCheckout(GatewayAccount $account, CheckoutRequest $request): CheckoutStart
    {
        $session = $this->client($account)->checkout->sessions->create([
            'mode' => 'payment',
            'client_reference_id' => $request->orderReference,
            'metadata' => ['order' => $request->orderReference],
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($request->total->currency), 'unit_amount' => $request->total->minor, 'product_data' => ['name' => $request->description],
            ]]],
            'success_url' => $request->returnUrl,
            'cancel_url' => $request->cancelUrl,
        ], ['idempotency_key' => $request->idempotencyKey]);

        return new CheckoutStart((string) $session->url, (string) $session->id);
    }

    public function verifyWebhook(GatewayAccount $account, Request $request): VerifiedEvent
    {
        $secret = (string) $account->webhook_secret;
        if ($secret === '') {
            throw new InvalidWebhook('No webhook secret configured.');
        }
        $event = null;
        // After a rotation the previous secret keeps verifying for 24 hours (Stripe signs with both while rolling).
        foreach (array_filter([$secret, $account->previousWebhookSecret()]) as $candidate) {
            try {
                $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature', ''), $candidate, self::TOLERANCE_SECONDS);
                break;
            } catch (SignatureVerificationException|UnexpectedValueException) {
            }
        }
        if ($event === null) {
            throw new InvalidWebhook('Stripe signature or payload rejected.');
        }
        if ($event->livemode) {
            throw new InvalidWebhook('Live-mode events are not accepted.');
        }

        return new VerifiedEvent((string) $event->id, (string) $event->type, (array) json_decode($request->getContent(), true));
    }

    public function fetchPayment(GatewayAccount $account, string $providerRef): PaymentSnapshot
    {
        return $this->observePayment($account, $providerRef);
    }

    public function observePayment(GatewayAccount $account, string $providerRef): PaymentSnapshot
    {
        $session = $this->client($account)->checkout->sessions->retrieve($providerRef);
        $status = match (true) {
            $session->payment_status === 'paid' => 'succeeded',
            $session->status === 'expired' => 'canceled',
            default => 'pending',
        };

        return new PaymentSnapshot($providerRef, $status, Money::of((int) $session->amount_total, strtoupper((string) $session->currency)),
            $session->client_reference_id, $account->merchant_ref, $session->livemode ? 'live' : 'sandbox', ...($status === 'succeeded' ? $this->paid($account, $session->payment_intent) : [null, []]));
    }

    /**
     * Stripe's dispute, fresh (Clubarr-dev #46). Statuses Stripe adds later become "unknown" (review), never a guess.
     */
    public function fetchDispute(GatewayAccount $account, string $providerDisputeRef): DisputeSnapshot
    {
        $d = $this->client($account)->disputes->retrieve($providerDisputeRef);
        $status = match ((string) $d->status) {
            'needs_response', 'warning_needs_response' => 'needs_response',
            'under_review', 'warning_under_review' => 'under_review',
            'won' => 'won', 'lost' => 'lost', 'warning_closed' => 'closed',
            default => 'unknown',
        };
        $refs = [];
        $charge = is_string($d->charge) ? $d->charge : ($d->charge->id ?? null);
        $intent = is_string($d->payment_intent) ? $d->payment_intent : ($d->payment_intent->id ?? null);
        if (is_string($charge) && str_starts_with($charge, 'ch_')) {
            $refs[] = new TransactionRef('stripe_charge', $charge);
        }
        if (is_string($intent) && str_starts_with($intent, 'pi_')) {
            $refs[] = new TransactionRef('stripe_payment_intent', $intent);
        }
        $due = $d->evidence_details->due_by ?? null;

        return new DisputeSnapshot((string) $d->id, $status, Money::of((int) $d->amount, strtoupper((string) $d->currency)), $d->reason ?? null,
            $due ? Carbon::createFromTimestamp((int) $due) : null, null, $refs, $d->metadata['order'] ?? null, $d->livemode ? 'live' : 'sandbox');
    }

    /**
     * Stripe's fee comes from the balance transaction of the charge, in the balance (settlement) currency.
     * A missing or unreadable fee is reported as unknown, never guessed, and never blocks settlement.
     */
    /** Accepting a dispute closes it at Stripe (the buyer keeps the money). */
    public function acceptDispute(GatewayAccount $account, string $providerDisputeRef, string $idempotencyKey): DisputeSnapshot
    {
        $this->assertActionable($this->fetchDispute($account, $providerDisputeRef));
        $this->client($account)->disputes->close($providerDisputeRef, [], ['idempotency_key' => $idempotencyKey]);

        return $this->fetchDispute($account, $providerDisputeRef);
    }

    public function submitEvidence(GatewayAccount $account, string $providerDisputeRef, EvidenceRequest $evidence, string $idempotencyKey): DisputeSnapshot
    {
        $this->assertActionable($this->fetchDispute($account, $providerDisputeRef));
        $this->client($account)->disputes->update($providerDisputeRef, ['submit' => true, 'evidence' => array_filter([
            'product_description' => $evidence->productDescription, 'customer_communication' => $evidence->customerCommunication,
            'access_activity_log' => $evidence->accessActivityLog, 'uncategorized_text' => $evidence->explanation,
        ], fn ($v) => $v !== null && $v !== '')], ['idempotency_key' => $idempotencyKey]);

        return $this->fetchDispute($account, $providerDisputeRef);
    }

    private function assertActionable(DisputeSnapshot $dispute): void
    {
        if ($dispute->environment !== 'sandbox' || $dispute->status !== 'needs_response' || ($dispute->responseDueAt !== null && $dispute->responseDueAt->isPast())) {
            throw new RuntimeException('This dispute cannot be answered now (not awaiting a response, past its deadline, or not in sandbox).');
        }
    }

    /** @return array{0: ?Money, 1: list<TransactionRef>} the fee and the typed payment intent and charge ids of a paid session */
    private function paid(GatewayAccount $account, mixed $paymentIntent): array
    {
        $id = is_string($paymentIntent) ? $paymentIntent : ($paymentIntent->id ?? null);
        if (! is_string($id) || ! str_starts_with($id, 'pi_')) {
            return [null, []];
        }
        $refs = [new TransactionRef('stripe_payment_intent', $id)];
        try {
            $intent = $this->client($account)->paymentIntents->retrieve($id, ['expand' => ['latest_charge.balance_transaction']]);
            $charge = $intent->latest_charge ?? null;
            $tx = $charge->balance_transaction ?? null;
        } catch (Throwable $e) {
            report($e);

            return [null, $refs];
        }
        if (is_object($charge) && is_string($charge->id ?? null) && str_starts_with($charge->id, 'ch_')) {
            $refs[] = new TransactionRef('stripe_charge', $charge->id);
        }
        $fee = is_object($tx) && isset($tx->fee, $tx->currency) && (int) $tx->fee >= 0 ? Money::of((int) $tx->fee, strtoupper((string) $tx->currency)) : null;

        return [$fee, $refs];
    }

    public function refund(GatewayAccount $account, string $providerPaymentRef, Money $amount, string $idempotencyKey): RefundSnapshot
    {
        $client = $this->client($account);
        $session = $client->checkout->sessions->retrieve($providerPaymentRef);
        $intent = is_string($session->payment_intent) ? $session->payment_intent : (string) ($session->payment_intent->id ?? '');
        if ($intent === '') {
            throw new RuntimeException('This checkout has no payment to refund.');
        }
        $refund = $client->refunds->create(['payment_intent' => $intent, 'amount' => $amount->minor], ['idempotency_key' => $idempotencyKey]);

        return new RefundSnapshot((string) $refund->id, (string) $refund->status, Money::of((int) $refund->amount, strtoupper((string) $refund->currency)));
    }

    public function createSubscription(GatewayAccount $account, SubscriptionRequest $request): CheckoutStart
    {
        $session = $this->client($account)->checkout->sessions->create([
            'mode' => 'subscription',
            'client_reference_id' => $request->orderReference,
            'metadata' => ['order' => $request->orderReference],
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($request->amount->currency), 'unit_amount' => $request->amount->minor, 'product_data' => ['name' => $request->description],
                'recurring' => ['interval' => $request->interval, 'interval_count' => $request->intervalCount],
            ]]],
            'subscription_data' => array_filter(['metadata' => ['order' => $request->orderReference], 'trial_period_days' => $request->trialDays > 0 ? $request->trialDays : null]),
            'success_url' => $request->returnUrl,
            'cancel_url' => $request->cancelUrl,
        ], ['idempotency_key' => $request->idempotencyKey]);

        // Until the buyer completes Checkout only the session exists; fetchSubscription() follows it to the subscription.
        return new CheckoutStart((string) $session->url, (string) $session->id);
    }

    public function fetchSubscription(GatewayAccount $account, string $providerRef): SubscriptionSnapshot
    {
        $client = $this->client($account);
        if (str_starts_with($providerRef, 'cs_')) {
            $session = $client->checkout->sessions->retrieve($providerRef);
            $subscriptionId = is_string($session->subscription) ? $session->subscription : ($session->subscription->id ?? null);
            if ($subscriptionId === null) {
                return new SubscriptionSnapshot($providerRef, $session->status === 'expired' ? 'expired' : 'pending', null, null, false, null,
                    $session->client_reference_id, $session->livemode ? 'live' : 'sandbox', null);
            }
            $providerRef = (string) $subscriptionId;
        }
        $sub = $client->subscriptions->retrieve($providerRef, ['expand' => ['latest_invoice']]);
        $item = $sub->items->data[0] ?? null;
        $start = $item->current_period_start ?? $sub->current_period_start ?? null;
        $end = $item->current_period_end ?? $sub->current_period_end ?? null;
        $status = match ((string) $sub->status) {
            'active' => 'active', 'trialing' => 'trialing', 'past_due' => 'past_due', 'canceled' => 'canceled',
            'incomplete_expired' => 'expired', 'unpaid', 'paused' => 'suspended', default => 'pending',
        };
        $invoice = $sub->latest_invoice;
        $payment = null;
        if (is_object($invoice) && ($invoice->status ?? null) === 'paid') {
            $line = $invoice->lines->data[0] ?? null;
            $amount = Money::of((int) $invoice->amount_paid, strtoupper((string) $invoice->currency));
            $payment = new SubscriptionPayment((string) $invoice->id, $amount, Carbon::createFromTimestamp((int) ($line->period->start ?? $start)),
                Carbon::createFromTimestamp((int) ($line->period->end ?? $end)), true, $amount->minor === 0 && $status === 'trialing');
        }

        return new SubscriptionSnapshot((string) $sub->id, $status, $start ? Carbon::createFromTimestamp((int) $start) : null, $end ? Carbon::createFromTimestamp((int) $end) : null,
            (bool) $sub->cancel_at_period_end, $sub->trial_end ? Carbon::createFromTimestamp((int) $sub->trial_end) : null,
            $sub->metadata['order'] ?? null, $sub->livemode ? 'live' : 'sandbox', $payment);
    }

    /** The customer comes from the provider's own subscription object, never from the request; test mode only. */
    public function portalUrl(GatewayAccount $account, string $providerSubscriptionRef, string $returnUrl): string
    {
        if (! str_starts_with($providerSubscriptionRef, 'sub_')) {
            throw new RuntimeException('The subscription is not active at Stripe yet.');
        }
        $client = $this->client($account);
        $subscription = $client->subscriptions->retrieve($providerSubscriptionRef);
        $customer = is_string($subscription->customer) ? $subscription->customer : ($subscription->customer->id ?? null);
        if ($subscription->livemode || ! is_string($customer) || ! str_starts_with($customer, 'cus_')) {
            throw new RuntimeException('Stripe returned no test-mode customer for this subscription.');
        }
        $session = $client->billingPortal->sessions->create(['customer' => $customer, 'return_url' => $returnUrl]);
        $url = (string) $session->url;
        if (! str_starts_with($url, 'https://billing.stripe.com/')) {
            throw new RuntimeException('Stripe returned an unexpected portal address.');
        }

        return $url;
    }

    public function cancelSubscription(GatewayAccount $account, string $providerRef, bool $atPeriodEnd): SubscriptionSnapshot
    {
        $client = $this->client($account);
        $atPeriodEnd ? $client->subscriptions->update($providerRef, ['cancel_at_period_end' => true]) : $client->subscriptions->cancel($providerRef);

        return $this->fetchSubscription($account, $providerRef);
    }

    public function documentedCurrencies(): array
    {
        $rows = [];
        foreach (self::MINIMUMS as $currency => $minimum) {
            if (Currencies::supported($currency)) {
                $rows[] = ['currency' => $currency, 'exponent' => Currencies::exponent($currency), 'min_amount_minor' => $minimum,
                    'one_time' => true, 'subscriptions' => false];
            }
        }

        return $rows;
    }

    private function client(GatewayAccount $account): StripeClient
    {
        $key = (string) ($account->credentials['secret_key'] ?? '');
        if (! preg_match('/^(sk|rk)_test_[A-Za-z0-9]+$/', $key)) {
            throw new RuntimeException('Only Stripe test-mode keys are allowed.');
        }

        return new StripeClient(['api_key' => $key, 'stripe_version' => $account->api_version ?: ApiVersion::CURRENT]);
    }
}
