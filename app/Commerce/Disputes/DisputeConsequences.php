<?php

namespace App\Commerce\Disputes;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Membership\Entitlement;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Order and access consequences of matched, verified sandbox dispute observations. No financial movements. */
final class DisputeConsequences
{
    public const KIND = 'commerce.dispute_consequences';

    public function apply(int $disputeId, int $revision): void
    {
        DB::transaction(function () use ($disputeId, $revision): void {
            DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->first();
            $candidate = DB::table('commerce_disputes as d')->join('commerce_payments as p', 'p.id', '=', 'd.payment_id')
                ->where('d.id', $disputeId)->first(['p.order_id']);
            if ($candidate === null) {
                return;
            }
            $original = Order::query()->findOrFail($candidate->order_id);
            $member = $original->user_id === null ? null : User::query()->lockForUpdate()->find($original->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($original->id);
            $dispute = DB::table('commerce_disputes')->where('id', $disputeId)->lockForUpdate()->first();
            if ($dispute === null || (int) $dispute->revision !== $revision || $dispute->match_state !== 'matched') {
                return;
            }
            $account = $order->gatewayAccount;
            $payment = DB::table('commerce_payments')->where('id', $dispute->payment_id)->lockForUpdate()->first();
            if ($account === null || $account->environment !== 'sandbox' || ! in_array($account->gateway, ['stripe', 'paypal'], true)
                || $payment === null || (int) $payment->order_id !== $order->id || (int) $payment->gateway_account_id !== $account->id
                || (int) $dispute->gateway_account_id !== $account->id || $order->payment_source !== 'gateway'
                || $order->currency !== $payment->currency || $payment->currency !== $dispute->currency
                || (int) $dispute->amount_minor < 1 || (int) $dispute->amount_minor > (int) $payment->amount_minor) {
                $this->review($order, $dispute->provider_dispute_ref, 'identity_mismatch');

                return;
            }
            $hold = DB::table('commerce_dispute_order_holds')->where('order_id', $order->id)->lockForUpdate()->first();
            $related = DB::table('commerce_disputes as d')->join('commerce_payments as p', 'p.id', '=', 'd.payment_id')
                ->where('p.order_id', $order->id);
            $refunds = DB::table('commerce_refunds as r')->join('commerce_payments as p', 'p.id', '=', 'r.payment_id')
                ->where('p.order_id', $order->id);
            if (in_array($dispute->status, ['won', 'closed'], true)) {
                if ($hold !== null && $hold->state === 'open' && $order->status === 'disputed'
                    && ! $order->legal_hold && ! (clone $related)->where(fn ($q) => $q->whereNotIn('d.status', ['won', 'closed'])
                        ->orWhere('d.match_state', '!=', 'matched'))->exists()
                    && ! (clone $refunds)->whereIn('r.status', ['pending', 'succeeded'])->exists()
                    && in_array($hold->prior_status, ['fulfilled', 'paid', 'partially_fulfilled'], true)) {
                    $order->update(['status' => $hold->prior_status]);
                    DB::table('commerce_dispute_order_holds')->where('id', $hold->id)->update(['state' => 'resolved', 'updated_at' => now()]);
                    Audit::log('commerce.dispute_order_restored', $order, ['status' => $hold->prior_status]);
                }

                return;
            }
            if (! in_array($dispute->status, ['needs_response', 'under_review', 'lost'], true)) {
                return;
            }
            if ($order->status !== 'disputed') {
                if (! in_array($order->status, ['fulfilled', 'paid', 'partially_fulfilled'], true) || $order->legal_hold) {
                    $this->review($order, $dispute->provider_dispute_ref, 'order_requires_review');

                    return;
                }
                DB::table('commerce_dispute_order_holds')->updateOrInsert(['order_id' => $order->id],
                    ['prior_status' => $order->status, 'state' => 'open', 'created_at' => now(), 'updated_at' => now()]);
                $order->update(['status' => 'disputed']);
                Audit::log('commerce.dispute_order_held', $order, ['status' => $dispute->status]);
            }
            if ($dispute->status !== 'lost') {
                return; // Open disputes retain existing access.
            }
            // Never infer a refund, chargeback movement or fee from a dispute status.
            // Only a single, full, matched capture with no competing case qualifies for automatic access reversal.
            if (! config('clubarr.commerce_sandbox_dispute_access') || $member === null || $member->is_admin
                || $member->id !== $order->user_id || $order->legal_hold || $payment->subscription_id !== null
                || $payment->status !== 'succeeded' || (int) $payment->amount_minor !== $order->total_minor
                || (int) $dispute->amount_minor !== $order->total_minor
                || DB::table('commerce_payments')->where('order_id', $order->id)->count() !== 1
                || (clone $related)->count() !== 1 || (clone $refunds)->exists()
                || ! $this->reverseSimpleAccess($order, $member)) {
                $this->review($order, $dispute->provider_dispute_ref, 'access_projection_requires_review');
            }
        }, 3);
    }

    private function reverseSimpleAccess(Order $order, User $member): bool
    {
        $items = $order->items()->lockForUpdate()->get();
        $item = $items->count() === 1 ? $items->first() : null;
        if ($item === null || $item->kind !== 'access' || $item->quantity !== 1 || $item->fulfilment_status !== 'fulfilled'
            || $item->recipient_email !== null || $item->recipient_user_id !== null) {
            return false;
        }
        $grants = Entitlement::query()->where('user_id', $member->id)->lockForUpdate()->get();
        $grant = $grants->first(fn (Entitlement $g) => $g->source === 'order' && $g->source_ref === (string) $item->id);
        if ($grant !== null && $grant->status === 'revoked' && $grant->ended_reason === 'verified_lost_dispute') {
            return true;
        }
        $legacy = $grants->first(fn (Entitlement $g) => $g->source === 'legacy' && $g->source_ref === (string) $member->id);
        $days = $order->snapshot['price']['access_days'] ?? null;
        if ($grants->count() !== 2 || $grant === null || $legacy === null || $grant->status !== 'active'
            || $legacy->status !== 'active' || $legacy->ends_at === null || ! $legacy->ends_at->isFuture()
            || $grant->ends_at === null || $member->access_expires_at === null
            || ! $member->access_expires_at->eq($grant->ends_at) || ! is_int($days) || $days < 1 || $days > 3650
            || ! $legacy->ends_at->copy()->addDays($days)->eq($grant->ends_at)) {
            return false;
        }
        $grant->update(['status' => 'revoked', 'ended_reason' => 'verified_lost_dispute']);
        $released = app(CapacityReservations::class)->endConvertedAccess($item);
        if (! $released && DB::table('commerce_capacity')->where('product_id', $item->product_id)->exists()) {
            throw new LogicException('Disputed access capacity needs reconciliation.');
        }
        $member->forceFill(['access_expires_at' => $legacy->ends_at, 'expiry_warned_at' => null])->save();
        Audit::log('commerce.dispute_access_revoked', $order, ['grant' => $grant->id]);

        return true;
    }

    private function review(Order $order, string $ref, string $reason): void
    {
        if (ReconciliationItem::query()->where('order_id', $order->id)->where('provider_ref', $ref)
            ->where('kind', 'dispute_access')->where('review_status', 'open')->exists()) {
            return;
        }
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $order->gateway_account_id, 'kind' => 'reference',
            'scope' => 'disputes', 'status' => 'completed', 'started_at' => now(), 'finished_at' => now(),
            'counts' => ['checked' => 1, 'mismatch' => 1]]);
        ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => $order->id, 'provider_ref' => $ref,
            'kind' => 'dispute_access', 'finding' => 'mismatch', 'review_status' => 'open', 'details' => ['reason' => $reason]]);
    }
}
