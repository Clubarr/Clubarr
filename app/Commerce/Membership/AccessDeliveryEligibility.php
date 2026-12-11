<?php

namespace App\Commerce\Membership;

use App\Enums\AccountStatus;
use App\Models\User;

/** Existing account extension eligibility, shared by checkout preflight and locked delivery. No provider writes. */
final class AccessDeliveryEligibility
{
    public const BLOCK_REASON = 'Access cannot be extended until an active media account and an existing access period are verified.';

    public static function eligible(?User $member): bool
    {
        return $member !== null && ! $member->is_admin && $member->disabled_at === null && $member->self_paused_at === null
            && $member->email_verified_at !== null && $member->access_expires_at !== null && ! $member->hasAccessExpired()
            && $member->serverAccounts()->where('status', AccountStatus::Active)->whereNotNull('remote_id')
                ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->exists();
    }

    /** The new preflight is opt-in while the existing FakeGateway diagnostic paths are kept available. */
    public static function purchaseBlockReason(User $member, string $kind): ?string
    {
        return config('clubarr.commerce_access_preflight') && $kind === 'access' && ! self::eligible($member)
            ? self::BLOCK_REASON : null;
    }
}
