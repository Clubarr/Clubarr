<?php

namespace App\Commerce\Membership;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Opt-in sandbox policy: only an unambiguous single access extension may be reversed automatically. */
final class RefundAccessConsequences
{
    public const KIND = 'commerce.refund_access';

    public function apply(int $refundId): void
    {
        if (! config('clubarr.commerce_sandbox_refund_access') || ! config('clubarr.commerce_fake_gateway')) {
            throw new InvalidArgumentException('Sandbox refund access processing is unavailable.');
        }

        DB::transaction(function () use ($refundId): void {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            $refund = DB::table('commerce_refunds as r')->join('commerce_payments as p', 'p.id', '=', 'r.payment_id')
                ->where('r.id', $refundId)->where('r.status', 'succeeded')->whereNotNull('r.provider_refund_ref')
                ->whereNotNull('r.confirmed_at')->first(['r.payment_id', 'p.order_id']);
            if ($refund === null || $enabled !== '1') {
                throw new InvalidArgumentException('Confirmed sandbox refund required.');
            }
            $candidate = Order::query()->findOrFail($refund->order_id);
            $member = $candidate->user_id === null ? null : User::query()->lockForUpdate()->find($candidate->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($candidate->id);
            $account = $order->gatewayAccount;
            $payment = DB::table('commerce_payments')->where('id', $refund->payment_id)->lockForUpdate()->first();
            if ($account === null || $account->gateway !== 'fake' || $account->environment !== 'sandbox'
                || $payment === null || (int) $payment->order_id !== $order->id || (int) $payment->gateway_account_id !== $account->id
                || $payment->subscription_id !== null || $payment->currency !== $order->currency
                || $payment->provider_payment_ref !== $order->checkout_ref || $order->payment_source !== 'gateway'
                || (int) $payment->amount_minor !== $order->total_minor || $payment->status !== 'refunded' || $order->status !== 'refunded') {
                throw new InvalidArgumentException('Only fully refunded sandbox one-time orders qualify.');
            }
            $total = (int) DB::table('commerce_refunds')->where('payment_id', $payment->id)->where('status', 'succeeded')
                ->whereNotNull('provider_refund_ref')->whereNotNull('confirmed_at')->where('currency', $order->currency)->sum('amount_minor');
            if ($total !== $order->total_minor || DB::table('commerce_refunds')->where('payment_id', $payment->id)->where('status', 'pending')->exists()) {
                throw new InvalidArgumentException('Refund ledger is not fully reconciled.');
            }

            $items = $order->items()->lockForUpdate()->get();
            $item = $items->count() === 1 ? $items->first() : null;
            if ($member === null || $member->is_admin || $member->id !== $order->user_id || $order->legal_hold
                || $item === null || $item->kind !== 'access' || $item->quantity !== 1 || $item->fulfilment_status !== 'fulfilled'
                || $item->recipient_email !== null || $item->recipient_user_id !== null) {
                $this->review($order, 'unsupported_access_case');

                return;
            }

            $grants = Entitlement::query()->where('user_id', $member->id)->lockForUpdate()->get();
            $grant = $grants->first(fn (Entitlement $g) => $g->source === 'order' && $g->source_ref === (string) $item->id);
            if ($grant !== null && $grant->status === 'revoked' && $grant->ended_reason === 'verified_refund') {
                return;
            }
            $legacy = $grants->first(fn (Entitlement $g) => $g->source === 'legacy' && $g->source_ref === (string) $member->id);
            $days = $order->snapshot['price']['access_days'] ?? null;
            // Do not infer the origin of a manual extension or subtract days from another purchased grant.
            if ($grants->count() !== 2 || $grant === null || $legacy === null || $grant->status !== 'active'
                || $legacy->status !== 'active' || $legacy->ends_at === null || ! $legacy->ends_at->isFuture()
                || $grant->ends_at === null || $member->access_expires_at === null
                || ! $member->access_expires_at->eq($grant->ends_at) || ! is_int($days) || $days < 1 || $days > 3650
                || ! $legacy->ends_at->copy()->addDays($days)->eq($grant->ends_at)) {
                $this->review($order, 'access_projection_requires_review');

                return;
            }
            $grant->update(['status' => 'revoked', 'ended_reason' => 'verified_refund']);
            app(CapacityReservations::class)->endConvertedAccess($item);
            // Do not enable/disable or remove remote accounts, or change independent member restrictions.
            $member->forceFill(['access_expires_at' => $legacy->ends_at, 'expiry_warned_at' => null])->save();
            Audit::log('commerce.refund_access_revoked', $order, ['grant' => $grant->id]);
        }, 3);
    }

    private function review(Order $order, string $reason): void
    {
        if (ReconciliationItem::query()->where('order_id', $order->id)->where('kind', 'refund_access')->where('review_status', 'open')->exists()) {
            return;
        }
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $order->gateway_account_id, 'kind' => 'reference',
            'scope' => 'refunds', 'status' => 'completed', 'started_at' => now(), 'finished_at' => now(),
            'counts' => ['checked' => 1, 'mismatch' => 1]]);
        ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => $order->id, 'provider_ref' => $order->checkout_ref,
            'kind' => 'refund_access', 'finding' => 'mismatch', 'review_status' => 'open', 'details' => ['reason' => $reason]]);
    }
}
