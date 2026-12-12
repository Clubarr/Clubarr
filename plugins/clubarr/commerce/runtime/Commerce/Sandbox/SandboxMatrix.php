<?php

namespace App\Commerce\Sandbox;

use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\Data\SubscriptionRequest;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\SubscriptionGateway;
use App\Commerce\Support\Money;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stripe\Stripe;
use Stripe\Util\ApiVersion;
use Throwable;

/**
 * Revision 4 §11 sandbox matrix, automatic part. Runs only against a sandbox account (never live keys, never
 * in CI): connection, a one-time checkout and a subscription checkout are created and fetched back, nothing is
 * charged. Buyer steps (approve, pay, decline) are listed with their sandbox links for a person to complete;
 * verify() fetches the same objects again afterwards. Every run is a report with date, gateway, API version,
 * mode, steps and provider object ids, for the private repository.
 */
final class SandboxMatrix
{
    public function __construct(private readonly GatewayRegistry $gateways) {}

    /** @return array{gateway: string, account: string, mode: string, api: string, started: string, steps: list<array<string, mixed>>, manual: list<string>} */
    public function run(GatewayAccount $account, string $currency, string $returnUrl): array
    {
        $this->assertSandbox($account);
        $gateway = $this->gateways->get($account->gateway);
        $report = ['gateway' => $account->gateway, 'account' => $account->public_id, 'mode' => $account->environment, 'api' => self::apiVersion($account->gateway),
            'started' => now()->toIso8601String(), 'steps' => [], 'manual' => []];
        $ref = 'sandbox-'.Str::lower((string) Str::ulid());

        $report['steps'][] = $this->step('connection', function () use ($gateway, $account): array {
            $r = $gateway->testConnection($account);

            return [$r->ok && $r->environment === 'sandbox', ['merchant' => $r->merchantRef, 'environment' => $r->environment, 'message' => $r->message]];
        });

        $report['steps'][] = $this->step('one_time_checkout', function () use ($gateway, $account, $currency, $returnUrl, $ref, &$report): array {
            $start = $gateway->createCheckout($account, new CheckoutRequest($ref, Money::of(100, $currency), 'Clubarr sandbox matrix', $returnUrl, $returnUrl, $ref.':one-time'));
            $fetched = $gateway->fetchPayment($account, $start->providerRef);
            $report['manual'][] = "One-time: pay with a sandbox buyer at {$start->redirectUrl} then run --verify={$start->providerRef}";
            $ok = $fetched->orderReference === $ref && $fetched->environment === 'sandbox' && $fetched->amount->minor === 100 && $fetched->status !== 'succeeded';

            return [$ok, ['provider_ref' => $start->providerRef, 'status' => $fetched->status, 'amount_minor' => $fetched->amount->minor, 'currency' => $fetched->amount->currency]];
        });

        if ($gateway instanceof SubscriptionGateway && $gateway->capabilities()->subscriptions) {
            $report['steps'][] = $this->step('subscription_checkout', function () use ($gateway, $account, $currency, $returnUrl, $ref, &$report): array {
                $start = $gateway->createSubscription($account, new SubscriptionRequest($ref.'-sub', Money::of(100, $currency), 'month', 1, 0, 'Clubarr sandbox matrix', $returnUrl, $returnUrl, $ref.':subscription'));
                $fetched = $gateway->fetchSubscription($account, $start->providerRef);
                $report['manual'][] = "Subscription: approve with a sandbox buyer at {$start->redirectUrl} then run --verify-subscription={$start->providerRef}";

                return [$fetched->status === 'pending' && $fetched->environment === 'sandbox', ['provider_ref' => $start->providerRef, 'status' => $fetched->status]];
            });
        }

        return $report;
    }

    /** @return array<string, mixed> fresh state of a payment or subscription created by an earlier run */
    public function verify(GatewayAccount $account, string $providerRef, bool $subscription): array
    {
        $this->assertSandbox($account);
        $gateway = $this->gateways->get($account->gateway);
        if ($subscription) {
            if (! $gateway instanceof SubscriptionGateway) {
                throw new InvalidArgumentException('This gateway has no subscriptions.');
            }
            $s = $gateway->fetchSubscription($account, $providerRef);

            return ['provider_ref' => $s->providerRef, 'status' => $s->status, 'environment' => $s->environment, 'period_end' => $s->periodEnd?->toIso8601String(),
                'paid' => $s->lastPayment?->paid, 'amount_minor' => $s->lastPayment?->amount->minor];
        }
        $p = $gateway->fetchPayment($account, $providerRef);

        return ['provider_ref' => $p->providerRef, 'status' => $p->status, 'environment' => $p->environment, 'amount_minor' => $p->amount->minor, 'currency' => $p->amount->currency];
    }

    private function assertSandbox(GatewayAccount $account): void
    {
        if ($account->environment !== 'sandbox' || ! in_array($account->gateway, $this->gateways->available(), true)) {
            throw new InvalidArgumentException('The sandbox matrix runs only against an enabled sandbox account.');
        }
    }

    /** @param callable(): array{0: bool, 1: array<string, mixed>} $run @return array<string, mixed> */
    private function step(string $name, callable $run): array
    {
        try {
            [$ok, $details] = $run();

            return ['step' => $name, 'result' => $ok ? 'pass' : 'fail', 'details' => $details];
        } catch (Throwable $e) {
            return ['step' => $name, 'result' => 'error', 'details' => ['message' => mb_substr($e->getMessage(), 0, 300)]];
        }
    }

    private static function apiVersion(string $gateway): string
    {
        return match ($gateway) {
            'stripe' => 'stripe-php '.(class_exists(Stripe::class) ? Stripe::VERSION.' / API '.ApiVersion::CURRENT : '?'),
            'paypal' => 'PayPal REST v2 orders, v1 billing',
            default => $gateway,
        };
    }
}
