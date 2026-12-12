<?php

namespace App\Commerce\Checkout;

use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** Isolated FakeGateway diagnostic. Never creates an order or invokes the fulfilment or invoice engines. */
final class AdminTestPurchase
{
    /** @return array{status: string, amount: string, currency: string} */
    public function simulate(GatewayAccount $account, string $currency, string $outcome): array
    {
        if (! config('clubarr.commerce_fake_gateway') || $account->gateway !== 'fake'
            || $account->environment !== 'sandbox' || ! $account->enabled
            || ! in_array($outcome, ['succeeded', 'failed', 'canceled'], true)) {
            throw new InvalidArgumentException('Invalid test purchase.');
        }
        $supported = $account->currencies()->where('currency', $currency)->where('one_time', true)->first();
        if ($supported === null) {
            throw new InvalidArgumentException('Test purchase currency is unavailable.');
        }
        $amount = Money::of(max(100, $supported->min_amount_minor), $currency);
        // Synthetic namespace cannot be an order ULID; no order/member can be found by this reference.
        $reference = 'admin-test:'.Str::ulid();
        $key = 'admin-test:'.Str::ulid();
        $gateway = app(FakeGateway::class);
        $providerRef = null;
        try {
            $start = $gateway->createCheckout($account, new CheckoutRequest($reference, $amount, 'Isolated admin test',
                route('filament.admin.studio.commerce.settings'), route('filament.admin.studio.commerce.settings'), $key));
            $providerRef = $start->providerRef;
            FakeGateway::complete($providerRef, $outcome);
            $payment = $gateway->fetchPayment($account, $providerRef);
            if ($payment->status !== $outcome || $payment->environment !== 'sandbox'
                || $payment->providerRef !== $providerRef || $payment->orderReference !== $reference
                || ! $payment->amount->equals($amount)) {
                throw new RuntimeException('Test purchase verification failed.');
            }

            return ['status' => $payment->status, 'amount' => $amount->decimal(), 'currency' => $amount->currency];
        } finally {
            if ($providerRef !== null) {
                Cache::forget('commerce:fake:payment:'.$providerRef);
            }
            Cache::forget('commerce:fake:idem:'.$account->id.':'.$key);
        }
    }
}
