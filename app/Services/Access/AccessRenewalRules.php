<?php

namespace App\Services\Access;

use App\Models\User;
use App\Support\AdminRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Internal shadow lifecycle writes. No job, payment or media-server dispatch. */
final class AccessRenewalRules
{
    public function __construct(private AccessCoordinator $coordinator, private AccessRenewalPeriod $period) {}

    /** A full admin records explicit consent; changing the choice invalidates pending work. */
    public function setOptIn(int $actorId, int $memberId, int $membershipId, bool $enabled, string $reason): int
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            $this->reject('A renewal reason is required.');
        }

        return DB::transaction(function () use ($actorId, $memberId, $membershipId, $enabled, $reason): int {
            $actor = User::query()->sharedLock()->find($actorId);
            if ($actor === null || ! AdminRole::full($actor)) {
                $this->reject('Full administrator required.');
            }
            $member = $this->coordinator->requireMember($memberId);
            $row = $this->membership($member, $membershipId);
            $this->requireRenewable($row);
            if ($enabled && ($member->disabled_at !== null || $member->self_paused_at !== null || $member->inactive_paused_at !== null)) {
                $this->reject('Member access is protected.');
            }
            $version = (int) $row->version;
            if ((bool) $row->auto_renew === $enabled) {
                return $version;
            }

            $duration = $row->renewal_duration_seconds ?? ((int) $row->ends_at - (int) $row->starts_at);
            $version++;
            DB::table('access_memberships')->where('id', $membershipId)->update([
                'auto_renew' => $enabled, 'renewal_duration_seconds' => $duration,
                'version' => $version, 'updated_at' => now(),
            ]);
            $this->event($memberId, 'renewal_choice', $membershipId.':'.$version, 'renewal_choice_changed', [
                'membership_id' => $membershipId, 'actor' => $actorId, 'enabled' => $enabled,
                'duration' => (int) $duration, 'version' => $version, 'reason' => $reason,
            ]);

            return $version;
        });
    }

    /** One due free renewal per expected version. No automatic catch-up or live access writes. */
    public function renewDue(int $memberId, int $membershipId, int $expectedVersion): int
    {
        return DB::transaction(function () use ($memberId, $membershipId, $expectedVersion): int {
            $member = $this->coordinator->requireMember($memberId);
            $row = $this->membership($member, $membershipId);
            $key = $membershipId.':'.$expectedVersion;
            $existing = DB::table('access_events')->where('user_id', $memberId)->where('source_type', 'free_renewal')->where('source_id', $key)->first();
            if ($existing !== null) {
                $details = json_decode((string) $existing->details, true, flags: JSON_THROW_ON_ERROR);

                return (int) $details['version'];
            }

            $this->requireRenewable($row);
            if ((int) $row->version !== $expectedVersion || ! $row->auto_renew || $row->renewal_duration_seconds === null
                || $member->disabled_at !== null || $member->self_paused_at !== null || $member->inactive_paused_at !== null) {
                $this->reject('Renewal is not enabled or its version is stale.');
            }
            $at = now()->getTimestamp();
            $end = (int) $row->ends_at;
            if ($at < $end) {
                $this->reject('The membership is not due.');
            }
            $duration = (int) $row->renewal_duration_seconds;
            if ($duration < 1 || $duration > PHP_INT_MAX - $at) {
                $this->reject('Invalid renewal duration.');
            }
            $next = $this->period->following($end, $at, $duration);
            // Extend a contiguous interval, but never invent access during a missed period.
            $start = $next['start'] === $end ? (int) $row->starts_at : $next['start'];
            $version = $expectedVersion + 1;
            DB::table('access_memberships')->where('id', $membershipId)->update([
                'starts_at' => $start, 'ends_at' => $next['end'], 'version' => $version, 'updated_at' => now(),
            ]);
            $this->event($memberId, 'free_renewal', $key, 'free_renewal_recorded', [
                'membership_id' => $membershipId, 'previous_start' => (int) $row->starts_at,
                'previous_end' => $end, 'period' => $next, 'version' => $version,
            ]);

            return $version;
        });
    }

    private function membership(User $member, int $membershipId): stdClass
    {
        $row = DB::table('access_memberships')->where('id', $membershipId)->where('user_id', $member->id)->first();
        if ($row === null) {
            $this->reject('Membership not found.');
        }

        return $row;
    }

    private function requireRenewable(stdClass $row): void
    {
        if ($row->source_type !== 'manual' || $row->price_kind !== 'free' || $row->status !== 'active'
            || $row->is_trial || $row->starts_at === null || $row->ends_at === null
            || (int) $row->starts_at < 1 || (int) $row->ends_at <= (int) $row->starts_at) {
            $this->reject('Only finite active free memberships may renew automatically.');
        }
    }

    private function event(int $memberId, string $source, string $key, string $kind, array $details): void
    {
        DB::table('access_events')->insert([
            'user_id' => $memberId, 'source_type' => $source, 'source_id' => $key, 'kind' => $kind,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['access' => $message]);
    }
}
