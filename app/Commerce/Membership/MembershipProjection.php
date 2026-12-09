<?php

namespace App\Commerce\Membership;

use App\Commerce\CommerceMode;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Read-only projection groundwork. No server calls, member updates or scheduled activation. */
final class MembershipProjection
{
    public function __construct(private readonly CommerceMode $mode) {}

    public function preview(User $member): ?Carbon
    {
        if (! $this->mode->enabled() || $member->is_admin) {
            return $member->access_expires_at;
        }

        $grants = Entitlement::query()->where('user_id', $member->id);
        if (! (clone $grants)->exists()) {
            return $member->access_expires_at;
        }

        $at = now();
        $current = $grants->whereIn('status', ['active', 'grace'])->where('starts_at', '<=', $at)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $at));
        if ((clone $current)->whereNull('ends_at')->exists()) {
            return null;
        }
        $latest = $current->orderByDesc('ends_at')->first();

        // Null means indefinite access, not absence of access. With no valid
        // grant, produce an expired timestamp, never an unlimited grant.
        return $latest?->ends_at ?? $at->copy()->subSecond();
    }
}
