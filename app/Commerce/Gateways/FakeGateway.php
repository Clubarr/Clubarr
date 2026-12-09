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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A gateway for development and tests only (enabled by CLUBARR_COMMERCE_FAKE_GATEWAY). It keeps
 * payments in the cache and signs webhooks like Stripe: "t=<unix>,v1=<hmac-sha256(secret, t.body)>".
 */
final class FakeGateway implements Gateway
{
    private const TOLERANCE_SECONDS = 300;

    private const TTL_SECONDS = 7 * 86_400;

    public function key(): string
    {
        return 'fake';
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(oneTime: true, subscriptions: false, partialRefund: true, customerPortal: false, taxCalculation: false);
    }

    public function testConnection(GatewayAccount $account): ConnectionResult
    {
        return new ConnectionResult(true, 'fake-merchant', 'sandbox', __('Test gateway reachable. No money moves.'));
    }

    public function createCheckout(GatewayAccount $account, CheckoutRequest $request): CheckoutStart
    {
        $ref = Cache::remember('commerce:fake:idem:'.$account->id.':'.$request->idempotencyKey, self::TTL_SECONDS, function () use ($request): string {
            $ref = 'fake_'.Str::lower((string) Str::ulid());
            Cache::put('commerce:fake:payment:'.$ref, ['status' => 'pending', 'amount' => $request->total->minor, 'currency' => $request->total->currency,
                'order' => $request->orderReference, 'refunded' => 0], self::TTL_SECONDS);

            return $ref;
        });

        return new CheckoutStart($request->returnUrl.(str_contains($request->returnUrl, '?') ? '&' : '?').'fake_ref='.$ref, $ref);
    }

    public function verifyWebhook(GatewayAccount $account, Request $request): VerifiedEvent
    {
        $header = (string) $request->header('Fake-Signature', '');
        if (! preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m) || (string) $account->webhook_secret === '') {
            throw new InvalidWebhook('Missing or malformed signature.');
        }
        if (abs(now()->getTimestamp() - (int) $m[1]) > self::TOLERANCE_SECONDS) {
            throw new InvalidWebhook('Signature timestamp outside the tolerance.');
        }
        if (! hash_equals(self::sign((string) $account->webhook_secret, $request->getContent(), (int) $m[1]), $header)) {
            throw new InvalidWebhook('Signature mismatch.');
        }
        $body = json_decode($request->getContent(), true);
        if (! is_array($body) || ! is_string($body['id'] ?? null) || ! is_string($body['type'] ?? null) || $body['id'] === '') {
            throw new InvalidWebhook('Malformed event.');
        }

        return new VerifiedEvent(Str::limit($body['id'], 190, ''), Str::limit($body['type'], 100, ''), $body);
    }

    public function fetchPayment(GatewayAccount $account, string $providerRef): PaymentSnapshot
    {
        $p = Cache::get('commerce:fake:payment:'.$providerRef) ?? throw new RuntimeException('Unknown fake payment.');

        return new PaymentSnapshot($providerRef, $p['status'], Money::of($p['amount'], $p['currency']), $p['order'], 'fake-merchant', 'sandbox');
    }

    public function refund(GatewayAccount $account, string $providerPaymentRef, Money $amount, string $idempotencyKey): RefundSnapshot
    {
        $key = 'commerce:fake:payment:'.$providerPaymentRef;
        $refundRef = Cache::remember('commerce:fake:refund:'.$idempotencyKey, self::TTL_SECONDS, function () use ($key, $amount): string {
            $p = Cache::get($key) ?? throw new RuntimeException('Unknown fake payment.');
            if ($p['status'] !== 'succeeded' && $p['status'] !== 'partially_refunded') {
                throw new RuntimeException('Only a succeeded payment can be refunded.');
            }
            $p['refunded'] += $amount->minor;
            $p['status'] = $p['refunded'] >= $p['amount'] ? 'refunded' : 'partially_refunded';
            Cache::put($key, $p, self::TTL_SECONDS);

            return 'fake_re_'.Str::lower((string) Str::ulid());
        });

        return new RefundSnapshot($refundRef, 'succeeded', $amount);
    }

    public function documentedCurrencies(): array
    {
        return array_map(fn (string $c) => ['currency' => $c, 'exponent' => Currencies::exponent($c), 'min_amount_minor' => 50,
            'one_time' => true, 'subscriptions' => false], Currencies::codes());
    }

    /** Sets the outcome of a fake payment (tests and the dev approval page). */
    public static function complete(string $providerRef, string $status): void
    {
        $key = 'commerce:fake:payment:'.$providerRef;
        $p = Cache::get($key) ?? throw new RuntimeException('Unknown fake payment.');
        Cache::put($key, ['status' => $status] + $p, self::TTL_SECONDS);
    }

    public static function sign(string $secret, string $body, int $time): string
    {
        return 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, $secret);
    }
}
