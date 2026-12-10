<?php

namespace App\Commerce\Payments;

use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Orders\Order;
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
        $account = $order->gatewayAccount;
        if ($order->payment_source !== 'gateway' || $account === null
            || $account->gateway !== 'fake' || $account->environment !== 'sandbox'
            || $payment->environment !== $account->environment || $payment->status !== 'succeeded'
            || $payment->providerRef === '' || $payment->providerRef !== $order->checkout_ref
            || $payment->orderReference !== $order->public_id
            || ($account->merchant_ref !== null && $payment->merchantRef !== $account->merchant_ref)
            || $payment->amount->currency !== $order->currency || $payment->amount->minor < $order->total_minor) {
            throw new InvalidArgumentException('Cannot record an unverified sandbox payment.');
        }

        DB::table('commerce_payments')->insertOrIgnore([
            'order_id' => $order->id,
            'gateway_account_id' => $account->id,
            'provider_payment_ref' => $payment->providerRef,
            'status' => 'succeeded',
            'amount_minor' => $payment->amount->minor,
            'currency' => $payment->amount->currency,
            'fee_minor' => null,
            'raw_status' => $payment->status,
            'last_fetched_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $record = DB::table('commerce_payments')->where('gateway_account_id', $account->id)
            ->where('provider_payment_ref', $payment->providerRef)->lockForUpdate()->first();
        if ($record === null || (int) $record->order_id !== $order->id
            || (int) $record->amount_minor !== $payment->amount->minor || $record->currency !== $payment->amount->currency) {
            throw new InvalidArgumentException('Payment ledger reference conflicts with verified capture.');
        }
    }
}
