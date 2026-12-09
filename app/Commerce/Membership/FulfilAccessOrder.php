<?php

namespace App\Commerce\Membership;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderItem;
use App\Commerce\Support\DomainEvents;
use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\MemberAdmin;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * F2 sandbox-only, extension-only delivery. It is intentionally not a new
 * remote provisioning or general entitlement synchronizer.
 */
final class FulfilAccessOrder
{
    public function __construct(
        private readonly LegacyEntitlements $legacy,
        private readonly MembershipProjection $projection,
        private readonly CapacityReservations $capacity,
        private readonly DomainEvents $events,
        private readonly GatewayRegistry $gateways,
        private readonly MemberAdmin $members,
    ) {}

    public function run(string $publicId): void
    {
        if (! config('clubarr.commerce_sandbox_fulfilment') || ! config('clubarr.commerce_fake_gateway')) {
            throw new InvalidArgumentException('Sandbox fulfilment is disabled.');
        }
        $candidate = Order::query()->where('public_id', $publicId)->firstOrFail();
        if ($candidate->status === 'fulfilled') {
            return;
        }
        $account = $candidate->gatewayAccount;
        if ($candidate->status !== 'paid' || $candidate->paid_at === null || $candidate->user_id === null
            || $candidate->payment_source !== 'gateway' || $candidate->checkout_ref === null
            || $account === null || $account->gateway !== 'fake' || $account->environment !== 'sandbox') {
            throw new InvalidArgumentException('This order is not a settled sandbox purchase.');
        }

        // Provider verification outside locks. A persisted paid status alone is not
        // enough to activate this optional development-only delivery path.
        $payment = $this->gateways->get('fake')->fetchPayment($account, $candidate->checkout_ref);
        if ($payment->status !== 'succeeded' || $payment->environment !== 'sandbox'
            || $payment->orderReference !== $candidate->public_id
            || ($account->merchant_ref !== null && $payment->merchantRef !== $account->merchant_ref)
            || $payment->amount->currency !== $candidate->currency || $payment->amount->minor < $candidate->total_minor) {
            throw new InvalidArgumentException('The settled sandbox payment could not be verified.');
        }

        $failure = DB::transaction(function () use ($candidate): ?string {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            if ($enabled !== '1') {
                throw new InvalidArgumentException('Commerce fulfilment is unavailable.');
            }
            $member = User::query()->lockForUpdate()->findOrFail($candidate->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($candidate->id);
            if ($order->status === 'fulfilled') {
                return null;
            }
            if ($order->status !== 'paid' || $order->paid_at === null || $order->user_id !== $member->id
                || $order->gateway_account_id !== $candidate->gateway_account_id || $order->checkout_ref !== $candidate->checkout_ref
                || $order->legal_hold) {
                throw new InvalidArgumentException('The order changed before delivery.');
            }
            $items = $order->items()->lockForUpdate()->get();
            if ($items->count() !== 1) {
                throw new InvalidArgumentException('Only single-item sandbox orders are supported.');
            }
            $item = $items->firstOrFail();
            $days = $order->snapshot['price']['access_days'] ?? null;
            if ($item->kind !== 'access' || $item->quantity !== 1 || ($order->snapshot['product']['kind'] ?? null) !== 'access'
                || ($order->snapshot['price']['public_id'] ?? null) !== $item->price->public_id
                || ! is_int($days) || $days < 1 || $days > 3650
                || $item->recipient_email !== null || $item->recipient_user_id !== null) {
                return $this->review($order, $item, 'unsupported_product');
            }
            if ($member->is_admin || $member->disabled_at !== null || $member->self_paused_at !== null
                || $member->email_verified_at === null || $member->access_expires_at === null || $member->hasAccessExpired()
                || ! $member->serverAccounts()->where('status', AccountStatus::Active)->whereNotNull('remote_id')
                    ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->exists()) {
                return $this->review($order, $item, 'member_requires_provisioning_review');
            }

            // Do not repair inconsistent historical grants or silently grant unlimited access.
            if (Entitlement::query()->where('source', 'order')->where('source_ref', (string) $item->id)->exists()) {
                return $this->review($order, $item, 'existing_grant_requires_review');
            }
            $this->legacy->capture($member);
            $projected = $this->projection->preview($member);
            if ($projected === null) {
                return $this->review($order, $item, 'indefinite_access_requires_review');
            }
            $end = $member->access_expires_at->gt($projected) ? $member->access_expires_at->copy() : $projected->copy();
            $end->addDays($days);

            // Settlement already converts the reservation; this repeat is idempotent.
            // Keep the capacity check and the grant in the same transaction.
            if (! $this->capacity->convert($item)) {
                $order->update(['status' => 'capacity_review']);

                return $this->review($order, $item, 'capacity_unavailable');
            }
            Entitlement::query()->create([
                'user_id' => $member->id, 'source' => 'order', 'source_ref' => (string) $item->id,
                'starts_at' => now(), 'ends_at' => $end, 'status' => 'active',
            ]);
            // Only extend the local date. Do not enable disabled remote accounts or
            // provision new ones on a simulated payment.
            $this->members->setEnd($member, $end, enableRemote: false);
            $item->update(['fulfilment_status' => 'fulfilled', 'fulfilment_error' => null, 'attempts' => $item->attempts + 1]);
            $order->update(['status' => 'fulfilled', 'fulfilled_at' => now()]);
            $this->events->record('commerce.fulfilled', $order, ['order' => $order->public_id, 'order_item' => $item->id, 'status' => 'fulfilled']);

            return null;
        }, 3);

        if ($failure !== null) {
            throw new InvalidArgumentException($failure);
        }
    }

    private function review(Order $order, OrderItem $item, string $reason): string
    {
        $changed = $item->fulfilment_status !== 'fulfilment_failed' || $item->fulfilment_error !== $reason;
        $item->update([
            'fulfilment_status' => 'fulfilment_failed', 'fulfilment_error' => $reason,
            'attempts' => min(32767, $item->attempts + 1),
        ]);
        if ($changed) {
            $this->events->record('commerce.fulfilment_failed', $order, [
                'order' => $order->public_id, 'order_item' => $item->id, 'status' => 'fulfilment_failed',
            ]);
        }

        return 'Sandbox delivery needs review: '.$reason;
    }
}
