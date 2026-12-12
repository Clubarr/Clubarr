<?php

namespace App\Commerce\Payments;

use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\Data\SubscriptionPayment;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** F9 provider capture ledger. No member grants, refunds or inferred gateway fees. */
final class PaymentLedger
{
    /**
     * Record a freshly fetched, verified sandbox capture within the locked order transaction.
     * The same provider reference may never be reassigned to another order or amount.
     */
    public function recordCapture(Order $order, PaymentSnapshot $payment): void
    {
        DB::transaction(function () use ($order, $payment): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $account = $locked->gatewayAccount;
            if ($locked->payment_source !== 'gateway' || $account === null
                || ! in_array($account->gateway, ['fake', 'stripe', 'paypal'], true) || $account->environment !== 'sandbox'
                || $payment->environment !== $account->environment || $payment->status !== 'succeeded'
                || $payment->providerRef === '' || strlen($payment->providerRef) > 190 || $payment->providerRef !== $locked->checkout_ref
                || $payment->orderReference !== $locked->public_id
                || ($account->merchant_ref !== null && $payment->merchantRef !== $account->merchant_ref)
                || $payment->amount->currency !== $locked->currency || $payment->amount->minor < $locked->total_minor) {
                throw new InvalidArgumentException('Cannot record an unverified sandbox payment.');
            }
            if ($account->gateway !== 'fake' && ($account->merchant_ref === null || $account->merchant_ref === ''
                || $payment->amount->minor !== $locked->total_minor || $payment->transactionRefs === [])) {
                throw new InvalidArgumentException('Provider capture requires a pinned merchant, exact amount and typed reference.');
            }
            foreach ($payment->transactionRefs as $ref) {
                if (! str_starts_with($ref->type, $account->gateway.'_')) {
                    throw new InvalidArgumentException('Provider transaction reference does not match the account.');
                }
            }

            $fee = $payment->fee !== null && $payment->fee->currency === $payment->amount->currency
                ? $payment->fee->minor : null;
            DB::table('commerce_payments')->insertOrIgnore([
                'order_id' => $locked->id,
                'gateway_account_id' => $account->id,
                'provider_payment_ref' => $payment->providerRef,
                'status' => 'succeeded',
                'amount_minor' => $payment->amount->minor,
                'currency' => $payment->amount->currency,
                'fee_minor' => $fee,
                'raw_status' => $payment->status,
                'last_fetched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $record = DB::table('commerce_payments')->where('gateway_account_id', $account->id)
                ->where('provider_payment_ref', $payment->providerRef)->lockForUpdate()->first();
            if ($record === null || $record->subscription_id !== null || (int) $record->order_id !== $locked->id
                || (int) $record->amount_minor !== $payment->amount->minor || $record->currency !== $payment->amount->currency
                || ($fee !== null && $record->fee_minor !== null && (int) $record->fee_minor !== $fee)) {
                throw new InvalidArgumentException('Payment ledger reference conflicts with verified capture.');
            }

            foreach ($payment->transactionRefs as $ref) {
                DB::table('commerce_payment_transaction_refs')->insertOrIgnore([
                    'payment_id' => $record->id, 'gateway_account_id' => $account->id,
                    'type' => $ref->type, 'provider_ref' => $ref->ref, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $alias = DB::table('commerce_payment_transaction_refs')->where('gateway_account_id', $account->id)
                    ->where('type', $ref->type)->where('provider_ref', $ref->ref)->lockForUpdate()->first();
                if ($alias === null || (int) $alias->payment_id !== (int) $record->id) {
                    throw new InvalidArgumentException('Provider transaction reference conflicts with recorded capture.');
                }
            }
            DB::table('commerce_payments')->where('id', $record->id)->update([
                'fee_minor' => $record->fee_minor ?? $fee, 'last_fetched_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    /** Called only after fresh provider and paid-period validation, inside the subscription lock. */
    public function recordPeriod(Subscription $subscription, SubscriptionPayment $payment): void
    {
        $account = $subscription->gatewayAccount;
        $order = $subscription->order;
        $start = $payment->periodStart->getTimestamp();
        $end = $payment->periodEnd->getTimestamp();
        if ($account->gateway !== 'fake' || $account->environment !== 'sandbox'
            || $order->payment_source !== 'gateway' || $order->gateway_account_id !== $account->id
            || ! $payment->paid || $payment->trial || $payment->amount->minor < 1
            || $payment->reference === '' || strlen($payment->reference) > 190
            || $payment->amount->currency !== $order->currency || $start < 0 || $end <= $start) {
            throw new InvalidArgumentException('Cannot record an unverified sandbox subscription payment.');
        }

        DB::table('commerce_payments')->insertOrIgnore([
            'order_id' => $order->id,
            'subscription_id' => $subscription->id,
            'gateway_account_id' => $account->id,
            'provider_payment_ref' => $payment->reference,
            'status' => 'succeeded',
            'amount_minor' => $payment->amount->minor,
            'currency' => $payment->amount->currency,
            'fee_minor' => null,
            'raw_status' => 'succeeded',
            'period_start_epoch' => $start,
            'period_end_epoch' => $end,
            'last_fetched_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $record = DB::table('commerce_payments')->where('gateway_account_id', $account->id)
            ->where('provider_payment_ref', $payment->reference)->lockForUpdate()->first();
        if ($record === null || (int) $record->order_id !== $order->id || (int) $record->subscription_id !== $subscription->id
            || (int) $record->amount_minor !== $payment->amount->minor || $record->currency !== $payment->amount->currency
            || (int) $record->period_start_epoch !== $start || (int) $record->period_end_epoch !== $end) {
            throw new InvalidArgumentException('Payment ledger reference conflicts with verified subscription period.');
        }

        // Do not move the latest-payment pointer backwards when a provider repeats an older period.
        $previousStart = $subscription->last_payment_id === null ? null : DB::table('commerce_payments')
            ->where('id', $subscription->last_payment_id)->where('subscription_id', $subscription->id)->value('period_start_epoch');
        if ($previousStart === null || $start > (int) $previousStart) {
            $subscription->forceFill(['last_payment_id' => (int) $record->id])->save();
        }
    }
}
