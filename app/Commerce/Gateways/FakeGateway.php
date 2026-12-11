<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\Capabilities;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\Data\ConnectionResult;
use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\Data\PlanChangeRequest;
use App\Commerce\Gateways\Data\RefundSnapshot;
use App\Commerce\Gateways\Data\SubscriptionPayment;
use App\Commerce\Gateways\Data\SubscriptionRequest;
use App\Commerce\Gateways\Data\SubscriptionSnapshot;
use App\Commerce\Gateways\Data\VerifiedEvent;
use App\Commerce\Support\Currencies;
use App\Commerce\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A gateway for development and tests only (enabled by CLUBARR_COMMERCE_FAKE_GATEWAY). It keeps
 * payments in the cache and signs webhooks like Stripe: "t=<unix>,v1=<hmac-sha256(secret, t.body)>".
 */
final class FakeGateway implements Gateway, PlanChangeGateway, SubscriptionGateway
{
    private const TOLERANCE_SECONDS = 300;

    private const TTL_SECONDS = 7 * 86_400;

    /** Fake subscriptions outlive several billing periods (dev and tests travel across renewals). */
    /** Test helper: the provider rejects plan changes. */
    public static bool $failPlanChanges = false;

    private const SUBSCRIPTION_TTL_SECONDS = 400 * 86_400;

    public function key(): string
    {
        return 'fake';
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(oneTime: true, subscriptions: true, partialRefund: true, customerPortal: false, taxCalculation: false);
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
        return $this->observePayment($account, $providerRef);
    }

    public function observePayment(GatewayAccount $account, string $providerRef): PaymentSnapshot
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

    public function createSubscription(GatewayAccount $account, SubscriptionRequest $request): CheckoutStart
    {
        $ref = Cache::remember('commerce:fake:sub-idem:'.$account->id.':'.$request->idempotencyKey, self::TTL_SECONDS, function () use ($request): string {
            $ref = 'fake_sub_'.Str::lower((string) Str::ulid());
            Cache::put('commerce:fake:sub:'.$ref, ['status' => 'pending', 'order' => $request->orderReference, 'amount' => $request->amount->minor,
                'currency' => $request->amount->currency, 'interval' => $request->interval, 'count' => $request->intervalCount,
                'cancel_at_period_end' => false, 'start' => null, 'end' => null, 'payment' => null], self::SUBSCRIPTION_TTL_SECONDS);

            return $ref;
        });

        return new CheckoutStart($request->returnUrl.(str_contains($request->returnUrl, '?') ? '&' : '?').'fake_ref='.$ref, $ref);
    }

    public function fetchSubscription(GatewayAccount $account, string $providerRef): SubscriptionSnapshot
    {
        $s = Cache::get('commerce:fake:sub:'.$providerRef) ?? throw new RuntimeException('Unknown fake subscription.');
        $payment = $s['payment'] === null ? null : new SubscriptionPayment($s['payment']['ref'], Money::of($s['payment']['amount'], $s['currency']),
            Carbon::parse($s['payment']['start']), Carbon::parse($s['payment']['end']), $s['payment']['paid'], false);

        return new SubscriptionSnapshot($providerRef, $s['status'], $s['start'] ? Carbon::parse($s['start']) : null, $s['end'] ? Carbon::parse($s['end']) : null,
            $s['cancel_at_period_end'], null, $s['order'], 'sandbox', $payment);
    }

    public function cancelSubscription(GatewayAccount $account, string $providerRef, bool $atPeriodEnd): SubscriptionSnapshot
    {
        self::changeSubscription($providerRef, fn (array $s) => $atPeriodEnd ? ['cancel_at_period_end' => true] + $s : ['status' => 'canceled'] + $s);

        return $this->fetchSubscription($account, $providerRef);
    }

    /** Test and dev helper: the buyer approved and the first period was paid. */
    public static function activateSubscription(string $providerRef, ?string $orderReference = null): void
    {
        self::changeSubscription($providerRef, function (array $s) use ($orderReference): array {
            $start = now();
            $end = self::addInterval($start->copy(), $s['interval'], $s['count']);

            return ['status' => 'active', 'order' => $orderReference ?? $s['order'], 'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(),
                'payment' => ['ref' => 'fake_inv_'.Str::lower((string) Str::ulid()), 'amount' => $s['amount'], 'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(), 'paid' => true]] + $s;
        });
    }

    public function scheduleChange(GatewayAccount $account, string $providerSubscriptionRef, PlanChangeRequest $request): string
    {
        if (self::$failPlanChanges) {
            throw new RuntimeException('The fake provider rejected the plan change.');
        }
        $ref = 'fake_chg_'.substr(hash('sha256', $request->idempotencyKey), 0, 24);
        self::changeSubscription($providerSubscriptionRef, fn (array $s) => ['change' => ['ref' => $ref, 'amount' => $request->amount->minor,
            'interval' => $request->interval, 'count' => $request->intervalCount]] + $s);

        return $ref;
    }

    public function cancelChange(GatewayAccount $account, string $providerSubscriptionRef, string $providerChangeRef): void
    {
        if (self::$failPlanChanges) {
            throw new RuntimeException('The fake provider rejected the cancellation.');
        }
        self::changeSubscription($providerSubscriptionRef, fn (array $s) => ['change' => null] + $s);
    }

    /** Test and dev helper: the next period starts; paid or failed. A scheduled change takes effect unless $applyChange is false. */
    public static function renewSubscription(string $providerRef, bool $paid, bool $applyChange = true): void
    {
        self::changeSubscription($providerRef, function (array $s) use ($paid, $applyChange): array {
            if ($applyChange && ($s['change'] ?? null) !== null) {
                $s = ['amount' => $s['change']['amount'], 'interval' => $s['change']['interval'], 'count' => $s['change']['count'], 'change' => null] + $s;
            }
            $start = Carbon::parse($s['end']);
            $end = self::addInterval($start->copy(), $s['interval'], $s['count']);

            return ['status' => $paid ? 'active' : 'past_due', 'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(),
                'payment' => ['ref' => 'fake_inv_'.Str::lower((string) Str::ulid()), 'amount' => $s['amount'], 'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(), 'paid' => $paid]] + $s;
        });
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    private static function changeSubscription(string $providerRef, callable $change): void
    {
        $key = 'commerce:fake:sub:'.$providerRef;
        Cache::put($key, $change(Cache::get($key) ?? throw new RuntimeException('Unknown fake subscription.')), self::SUBSCRIPTION_TTL_SECONDS);
    }

    private static function addInterval(Carbon $date, string $interval, int $count): Carbon
    {
        return match ($interval) {
            'day' => $date->addDays($count), 'week' => $date->addWeeks($count), 'year' => $date->addYearsNoOverflow($count),
            default => $date->addMonthsNoOverflow($count),
        };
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
