<?php

namespace App\Commerce\Membership;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Explicit lazy baseline capture; never invoked by an upgrade or by the preview. */
final class LegacyEntitlements
{
    public function capture(User $member): ?Entitlement
    {
        return DB::transaction(function () use ($member): ?Entitlement {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            if ($enabled !== '1') {
                return null;
            }
            $fresh = User::query()->lockForUpdate()->findOrFail($member->id);
            if ($fresh->is_admin) {
                return null;
            }

            // Do not turn a projected access date back into a new legacy grant.
            $existing = Entitlement::query()->where('source', 'legacy')->where('source_ref', (string) $fresh->id)->first();
            if ($existing !== null) {
                return $existing;
            }
            if (Entitlement::query()->where('user_id', $fresh->id)->exists()) {
                return null; // A baseline must be captured before the first managed grant.
            }

            $end = $fresh->access_expires_at;
            $start = $fresh->created_at ?? now();
            if ($end !== null && $end->lt($start)) {
                $start = $end->copy();
            }

            return Entitlement::query()->create([
                'user_id' => $fresh->id, 'source' => 'legacy', 'source_ref' => (string) $fresh->id,
                'starts_at' => $start, 'ends_at' => $end,
                'status' => $end !== null && $end->lte(now()) ? 'ended' : 'active',
            ]);
        }, 3);
    }
}
