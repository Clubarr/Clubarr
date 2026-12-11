<?php

namespace App\Commerce\Membership;

use App\Commerce\Fulfilment\FulfilmentDispatcher;
use App\Commerce\Fulfilment\FulfilmentHandler;
use App\Commerce\Fulfilment\FulfilmentReview;
use App\Commerce\Orders\OrderItem;
use App\Enums\AccountStatus;
use App\Services\MemberAdmin;

/** F2 sandbox-only, extension-only delivery; no remote provisioning or general entitlement synchronizer. */
final class FulfilAccessOrder implements FulfilmentHandler
{
    public function __construct(
        private readonly LegacyEntitlements $legacy,
        private readonly MembershipProjection $projection,
        private readonly MemberAdmin $members,
    ) {}

    /** Existing internal callers keep using the verified dispatcher path. */
    public function run(string $publicId): void
    {
        app(FulfilmentDispatcher::class)->run($publicId);
    }

    public function kind(): string
    {
        return 'access';
    }

    public function capable(): bool
    {
        return (bool) config('clubarr.commerce_sandbox_fulfilment') && (bool) config('clubarr.commerce_fake_gateway');
    }

    /** Called only by the dispatcher inside its verified, locked delivery transaction. */
    public function fulfil(OrderItem $item): void
    {
        $this->extend($item, 'order');
    }

    /** Internal zero-total path; caller must have authorised the claim and converted capacity. */
    public function fulfilZeroTotal(OrderItem $item): void
    {
        $order = $item->order;
        if (! config('clubarr.commerce_zero_total') || $order->payment_source !== 'none'
            || $order->status !== 'pending' || $order->total_minor !== 0 || $order->gateway_account_id !== null
            || $order->paid_at !== null || $order->checkout_ref !== null) {
            throw new FulfilmentReview('unsupported_product');
        }
        $this->extend($item, 'zero_total');
    }

    private function extend(OrderItem $item, string $source): void
    {
        $order = $item->order;
        $member = $order->buyer;
        $days = $order->snapshot['price']['access_days'] ?? null;
        if (($source === 'order' && ! $this->capable()) || $item->kind !== 'access' || $item->quantity !== 1
            || ! is_int($days) || $days < 1 || $days > 3650
            || $item->recipient_email !== null || $item->recipient_user_id !== null) {
            throw new FulfilmentReview('unsupported_product');
        }
        if ($member === null || $member->is_admin || $member->disabled_at !== null || $member->self_paused_at !== null
            || $member->email_verified_at === null || $member->access_expires_at === null || $member->hasAccessExpired()
            || ! $member->serverAccounts()->where('status', AccountStatus::Active)->whereNotNull('remote_id')
                ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->exists()) {
            throw new FulfilmentReview('member_requires_provisioning_review');
        }

        // Do not repair inconsistent historical grants or silently grant unlimited access.
        if (Entitlement::query()->where('source', $source)->where('source_ref', (string) $item->id)->exists()) {
            throw new FulfilmentReview('existing_grant_requires_review');
        }
        $this->legacy->capture($member);
        $projected = $this->projection->preview($member);
        if ($projected === null) {
            throw new FulfilmentReview('indefinite_access_requires_review');
        }
        $end = $member->access_expires_at->gt($projected) ? $member->access_expires_at->copy() : $projected->copy();
        $end->addDays($days);

        Entitlement::query()->create([
            'user_id' => $member->id, 'source' => $source, 'source_ref' => (string) $item->id,
            'starts_at' => now(), 'ends_at' => $end, 'status' => 'active',
        ]);
        // Only extend the local date. Do not enable disabled remote accounts or
        // provision new ones on a simulated payment.
        $this->members->setEnd($member, $end, enableRemote: false);
    }
}
