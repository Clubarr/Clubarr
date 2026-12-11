<?php

namespace App\Commerce\Payments;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Membership\RefundAccessConsequences;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Internal sandbox-only refund experiment. No public/admin route yet.
 * Reserve before provider I/O; an uncertain result remains pending for review, never retried automatically.
 * Verified refunds update order status; an opt-in access policy processes full refunds separately.
 */
final class SandboxRefunds
{
    public const NOTE_KIND = 'commerce.issue_refund_credit_note';

    public function refund(Order $order, Money $amount, string $requestKey, User $actor): int
    {
        if (! config('clubarr.commerce_fake_gateway') || $amount->minor < 1 || $requestKey === '' || strlen($requestKey) > 190) {
            throw new InvalidArgumentException('Invalid sandbox refund request.');
        }

        [$id, $new, $paymentRef, $captured, $accountId, $previous, $key] = DB::transaction(function () use ($order, $amount, $requestKey, $actor): array {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            $staff = User::query()->lockForUpdate()->findOrFail($actor->id);
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $account = $locked->gatewayAccount;
            if ($enabled !== '1' || ! $staff->is_admin || $staff->disabled_at !== null
                || $locked->payment_source !== 'gateway' || ! in_array($locked->status, ['fulfilled', 'partially_refunded', 'refunded'], true)
                || ($locked->snapshot['product']['kind'] ?? null) === 'subscription'
                || $account === null || $account->gateway !== 'fake' || $account->environment !== 'sandbox'
                || ! $account->enabled || $locked->checkout_ref === null || $locked->currency !== $amount->currency) {
                throw new InvalidArgumentException('Only completed sandbox one-time purchases can be tested here.');
            }

            $payment = DB::table('commerce_payments')->where('order_id', $locked->id)->where('gateway_account_id', $account->id)
                ->where('provider_payment_ref', $locked->checkout_ref)->lockForUpdate()->first();
            if ($payment === null || $payment->currency !== $amount->currency || (int) $payment->amount_minor !== $locked->total_minor) {
                throw new InvalidArgumentException('A matching recorded capture is required.');
            }
            $receipt = Invoice::query()->where('order_id', $locked->id)->where('source_ref', 'order:'.$locked->public_id)
                ->where('kind', 'receipt')->where('status', 'issued')->lockForUpdate()->first();
            if ($receipt === null || $receipt->currency !== $amount->currency || $receipt->gross_minor !== (int) $payment->amount_minor) {
                throw new InvalidArgumentException('A matching issued receipt is required.');
            }

            $key = hash('sha256', 'refund:'.$payment->id.':'.$requestKey);
            $existing = DB::table('commerce_refunds')->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                if ((int) $existing->amount_minor !== $amount->minor || $existing->currency !== $amount->currency
                    || $existing->status !== 'succeeded') {
                    throw new InvalidArgumentException('Refund request conflicts or needs review.');
                }

                return [(int) $existing->id, false, (string) $payment->provider_payment_ref, (int) $payment->amount_minor, $account->id, 0, $key];
            }
            if ($locked->status === 'refunded' || ! in_array($payment->status, ['succeeded', 'partially_refunded'], true)
                || DB::table('commerce_refunds')->where('payment_id', $payment->id)->where('status', 'pending')->exists()) {
                throw new InvalidArgumentException('Payment is not refundable or needs review.');
            }
            $previous = (int) DB::table('commerce_refunds')->where('payment_id', $payment->id)->where('status', 'succeeded')->sum('amount_minor');
            if ($amount->minor > (int) $payment->amount_minor - $previous) {
                throw new InvalidArgumentException('Refund exceeds the remaining captured amount.');
            }
            $id = (int) DB::table('commerce_refunds')->insertGetId([
                'payment_id' => $payment->id, 'invoice_id' => $receipt->id, 'requested_by' => $staff->id,
                'idempotency_key' => $key, 'amount_minor' => $amount->minor, 'currency' => $amount->currency,
                'status' => 'pending', 'reason' => 'Sandbox refund', 'initiated_by' => 'admin',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$id, true, (string) $payment->provider_payment_ref, (int) $payment->amount_minor, $account->id, $previous, $key];
        }, 3);

        if (! $new) {
            return $id;
        }

        // Do not call a provider under the reservation transaction or retry an uncertain call.
        $account = GatewayAccount::query()->findOrFail($accountId);
        $gateway = app(GatewayRegistry::class)->get('fake');
        if ($account->gateway !== 'fake' || $account->environment !== 'sandbox' || ! $account->enabled) {
            throw new RuntimeException('Sandbox refund account changed; review required.');
        }
        $before = $gateway->fetchPayment($account, $paymentRef);
        if ($before->environment !== 'sandbox' || $before->providerRef !== $paymentRef || $before->orderReference !== $order->public_id
            || ($account->merchant_ref !== null && $before->merchantRef !== $account->merchant_ref)
            || $before->status !== ($previous === 0 ? 'succeeded' : 'partially_refunded')
            || $before->amount->currency !== $amount->currency || $before->amount->minor !== $captured) {
            throw new RuntimeException('Sandbox refund payment mismatch; review required.');
        }
        $result = $gateway->refund($account, $paymentRef, $amount, $key);
        if ($result->status !== 'succeeded' || ! $result->amount->equals($amount)
            || $result->providerRefundRef === '' || strlen($result->providerRefundRef) > 190) {
            throw new RuntimeException('Sandbox refund result is uncertain; review required.');
        }
        $status = $amount->minor === $captured - $previous ? 'refunded' : 'partially_refunded';
        $after = $gateway->fetchPayment($account, $paymentRef);
        if ($after->status !== $status || $after->providerRef !== $paymentRef || $after->environment !== 'sandbox'
            || $after->orderReference !== $order->public_id || ! $after->amount->equals($before->amount)
            || $after->merchantRef !== $before->merchantRef) {
            throw new RuntimeException('Sandbox refund confirmation mismatch; review required.');
        }

        DB::transaction(function () use ($id, $result, $status, $order): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $refund = DB::table('commerce_refunds')->where('id', $id)->lockForUpdate()->first();
            if ($refund === null || $refund->status !== 'pending') {
                throw new RuntimeException('Refund reservation changed; review required.');
            }
            DB::table('commerce_refunds')->where('id', $id)->update([
                'status' => 'succeeded', 'provider_refund_ref' => $result->providerRefundRef,
                'confirmed_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('commerce_payments')->where('id', $refund->payment_id)->update([
                'status' => $status, 'raw_status' => $status, 'last_fetched_at' => now(), 'updated_at' => now(),
            ]);
            if (in_array($locked->status, ['fulfilled', 'partially_refunded'], true)) {
                $locked->update(['status' => $status]);
            }
            if ($status === 'refunded' && config('clubarr.commerce_sandbox_refund_access')) {
                app(Outbox::class)->add(RefundAccessConsequences::KIND, RefundAccessConsequences::KIND.':'.$id, ['refund' => $id]);
            }
            app(Outbox::class)->add(self::NOTE_KIND, self::NOTE_KIND.':'.$id, ['refund' => $id]);
            Audit::log('commerce.sandbox_refund_recorded', $order, ['refund' => $id, 'amount_minor' => $result->amount->minor, 'currency' => $result->amount->currency]);
        }, 3);

        return $id;
    }

    /** Retryable document side effect; never calls the payment gateway. */
    public function issueCreditNote(int $id): void
    {
        $refund = DB::table('commerce_refunds')->where('id', $id)->first();
        if ($refund === null || $refund->status !== 'succeeded' || $refund->provider_refund_ref === null) {
            throw new InvalidArgumentException('A confirmed refund is required.');
        }
        $receipt = Invoice::query()->findOrFail($refund->invoice_id);
        app(Invoices::class)->issueCreditNote($receipt, (string) $refund->provider_refund_ref,
            Money::of((int) $refund->amount_minor, (string) $refund->currency), (string) $refund->reason);
    }
}
