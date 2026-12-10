<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\Capabilities;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\Data\ConnectionResult;
use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\Data\RefundSnapshot;
use App\Commerce\Gateways\Data\VerifiedEvent;
use App\Commerce\Support\Currencies;
use App\Commerce\Support\Money;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * PayPal adapter (revision 4 §2, O1: official HTTPS endpoints through Laravel's Http client, no SDK).
 * Sandbox host only, so no real money moves. Orders v2 with intent CAPTURE: the buyer approves at PayPal,
 * then the server captures (idempotent PayPal-Request-Id). Webhooks are verified by PayPal's postback.
 */
final class PayPalGateway implements Gateway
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
        return new Capabilities(oneTime: true, subscriptions: false, partialRefund: true, customerPortal: false, taxCalculation: false);
    }

    public function testConnection(GatewayAccount $account): ConnectionResult
    {
        try {
            $this->token($account, fresh: true);
        } catch (RuntimeException $e) {
            return new ConnectionResult(false, null, 'sandbox', $e->getMessage());
        }

        return new ConnectionResult(true, null, 'sandbox', __('PayPal sandbox reachable. No money moves.'));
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
        try {
            $result = $this->json($this->api($account)->post('/v1/notifications/verify-webhook-signature', $headers + ['webhook_id' => $webhookId, 'webhook_event' => $event]), 'verify the webhook');
        } catch (RuntimeException) {
            throw new InvalidWebhook('PayPal could not verify the webhook.');
        }
        if (($result['verification_status'] ?? null) !== 'SUCCESS') {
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
        if (($order['status'] ?? '') === 'APPROVED') {
            $order = $this->json($this->api($account)->withHeaders(['PayPal-Request-Id' => 'capture:'.$providerRef])
                ->withBody('{}', 'application/json')->post("/v2/checkout/orders/{$ref}/capture"), 'capture the PayPal order');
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

        return new PaymentSnapshot($providerRef, $status, Money::fromDecimal((string) $amount['value'], (string) $amount['currency_code']),
            $unit['reference_id'] ?? null, $unit['payee']['merchant_id'] ?? null, 'sandbox');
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
