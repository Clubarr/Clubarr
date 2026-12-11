<?php

namespace App\Commerce\Checkout;

use App\Commerce\Catalogue\Price;
use App\Commerce\Gateways\Data\SubscriptionRequest;
use App\Commerce\Gateways\Data\SubscriptionSnapshot;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayCurrencies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** Fake provider only: no order, subscription, invoice, remote server or member records. */
final class AdminSubscriptionDiagnostic
{
    /** @return array{status: string, steps: list<string>} */
    public function run(GatewayAccount $account, Price $price, string $returnUrl): array
    {
        if (! config('clubarr.commerce_fake_gateway') || $account->gateway !== 'fake'
            || $account->environment !== 'sandbox' || ! $account->enabled
            || $price->product->kind !== 'subscription' || $price->interval === null
            || ! in_array($price->interval, Price::INTERVALS, true) || $price->interval_count < 1
            || $price->trial_days !== 0 || ! GatewayCurrencies::supports($account, $price->money(), true)) {
            throw new InvalidArgumentException('Unsupported subscription diagnostic.');
        }

        $gateway = app(FakeGateway::class);
        $reference = 'admin-test:'.Str::ulid();
        $key = 'admin-test:'.Str::ulid();
        $providerRef = null;
        try {
            $start = $gateway->createSubscription($account, new SubscriptionRequest(
                $reference, $price->money(), $price->interval, $price->interval_count,
                0, 'Clubarr subscription diagnostic', $returnUrl, $returnUrl, $key,
            ));
            $providerRef = $start->providerRef;
            FakeGateway::activateSubscription($providerRef);
            $initial = $gateway->fetchSubscription($account, $providerRef);
            $this->assertSnapshot($initial, $providerRef, $reference, $price, 'active', true);

            FakeGateway::renewSubscription($providerRef, true);
            $renewal = $gateway->fetchSubscription($account, $providerRef);
            $this->assertSnapshot($renewal, $providerRef, $reference, $price, 'active', true);
            if ($initial->periodEnd === null || $renewal->periodStart === null
                || ! $renewal->periodStart->equalTo($initial->periodEnd)
                || $renewal->lastPayment?->reference === $initial->lastPayment?->reference) {
                throw new RuntimeException('Invalid diagnostic renewal.');
            }

            FakeGateway::renewSubscription($providerRef, false);
            $failed = $gateway->fetchSubscription($account, $providerRef);
            $this->assertSnapshot($failed, $providerRef, $reference, $price, 'past_due', false);
            $canceled = $gateway->cancelSubscription($account, $providerRef, false);
            $this->assertSnapshot($canceled, $providerRef, $reference, $price, 'canceled', false);

            return ['status' => 'canceled', 'steps' => ['active', 'renewed', 'past_due', 'canceled']];
        } finally {
            if ($providerRef !== null) {
                Cache::forget('commerce:fake:sub:'.$providerRef);
            }
            Cache::forget('commerce:fake:sub-idem:'.$account->id.':'.$key);
        }
    }

    private function assertSnapshot(SubscriptionSnapshot $snapshot, string $providerRef, string $reference, Price $price, string $status, bool $paid): void
    {
        if ($snapshot->environment !== 'sandbox' || $snapshot->providerRef !== $providerRef
            || $snapshot->orderReference !== $reference || $snapshot->status !== $status
            || $snapshot->periodStart === null || $snapshot->periodEnd === null
            || ! $snapshot->periodEnd->greaterThan($snapshot->periodStart)
            || $snapshot->lastPayment === null || $snapshot->lastPayment->paid !== $paid
            || ! $snapshot->lastPayment->amount->equals($price->money())) {
            throw new RuntimeException('Subscription diagnostic could not be verified.');
        }
    }
}
