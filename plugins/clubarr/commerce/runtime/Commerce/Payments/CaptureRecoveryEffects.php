<?php

namespace App\Commerce\Payments;

use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Orders\Order;
use App\Plugins\Sdk\EffectIntent;
use App\Plugins\Sdk\Extensions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * SDK bridge for historical one-time sandbox captures. Never moves money,
 * grants access, or becomes another financial writer. Register only from the
 * future Commerce provider, not the existing core runtime or preview.
 */
final class CaptureRecoveryEffects
{
    public const KIND = 'capture-recorded';

    public function __construct(private readonly GatewayRegistry $gateways) {}

    public function register(Extensions $extensions): void
    {
        $extensions->effectHandler(self::KIND, function (EffectIntent $effect): void {
            if (! $this->confirmed($effect)) {
                throw new RuntimeException('Capture is not confirmed in both provider and ledger.');
            }
        });
        $extensions->effectReconciler(self::KIND, fn (EffectIntent $effect): bool => $this->confirmed($effect));
    }

    public function confirmed(EffectIntent $effect): bool
    {
        if ($effect->kind !== self::KIND || preg_match('/^order-([1-9][0-9]{0,17})$/D', $effect->reference, $matches) !== 1) {
            return false;
        }
        try {
            $order = Order::query()->find((int) $matches[1]);
            $account = $order?->gatewayAccount;
            if ($order === null || $order->payment_source !== 'gateway' || $order->checkout_ref === null
                || ($order->snapshot['product']['kind'] ?? null) === 'subscription'
                || $account === null || $account->environment !== 'sandbox' || ! $account->enabled
                || ! in_array($account->gateway, ['stripe', 'paypal'], true)
                || $account->merchant_ref === null || $account->merchant_ref === '') {
                return false;
            }
            $gateway = $this->gateways->get($account->gateway);
            if ($account->gateway === 'stripe') {
                // Stripe's PaymentSnapshot echoes the configured merchant; prove it independently.
                $connection = $gateway->testConnection($account);
                if (! $connection->ok || $connection->environment !== 'sandbox' || $connection->merchantRef !== $account->merchant_ref) {
                    return false;
                }
            }
            // PayPal's connection probe can create an order: use the pinned payee on the read-only fetch instead.
            $payment = $gateway->observePayment($account, $order->checkout_ref);
            if ($payment->status !== 'succeeded' || $payment->environment !== 'sandbox'
                || $payment->merchantRef !== $account->merchant_ref || $payment->providerRef !== $order->checkout_ref
                || $payment->orderReference !== $order->public_id || ! $payment->amount->equals($order->totalMoney())
                || $payment->transactionRefs === []) {
                return false;
            }

            return DB::transaction(function () use ($order, $account, $payment): bool {
                $current = Order::query()->lockForUpdate()->find($order->id);
                $currentAccount = $current?->gatewayAccount;
                if ($current === null || $currentAccount === null || $currentAccount->id !== $account->id
                    || ! $currentAccount->enabled || $currentAccount->environment !== $account->environment
                    || $currentAccount->gateway !== $account->gateway || $currentAccount->merchant_ref !== $account->merchant_ref
                    || $currentAccount->getRawOriginal('credentials') !== $account->getRawOriginal('credentials')
                    || $current->checkout_ref !== $payment->providerRef || ! $current->totalMoney()->equals($payment->amount)) {
                    return false;
                }
                $record = DB::table('commerce_payments')->where('order_id', $current->id)->where('gateway_account_id', $account->id)
                    ->where('provider_payment_ref', $payment->providerRef)->whereNull('subscription_id')
                    ->where('status', 'succeeded')->where('amount_minor', $payment->amount->minor)
                    ->where('currency', $payment->amount->currency)->first();
                if ($record === null) {
                    return false;
                }
                foreach ($payment->transactionRefs as $ref) {
                    if (! str_starts_with($ref->type, $account->gateway.'_') || ! DB::table('commerce_payment_transaction_refs')
                        ->where('payment_id', $record->id)->where('gateway_account_id', $account->id)
                        ->where('type', $ref->type)->where('provider_ref', $ref->ref)->exists()) {
                        return false;
                    }
                }
                if (in_array($current->status, ['expired', 'failed'], true)) {
                    return DB::table('commerce_reconciliation_items')->where('order_id', $current->id)->where('kind', 'late_capture')->exists();
                }

                return in_array($current->status, ['paid', 'fulfilled', 'partially_fulfilled', 'capacity_review'], true);
            });
        } catch (Throwable) {
            // Provider details and credentials must never be copied into an effect error.
            return false;
        }
    }
}
