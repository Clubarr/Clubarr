<?php

namespace App\Services\Access;

use App\Models\User;
use App\Support\AdminRole;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
            $this->coordinator->invalidate($memberId);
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

    /** @return list<array{member_id: int, membership_id: int, version: int, due_at: int}> */
    public function dueCandidates(int $at, int $afterId = 0, int $limit = 100, ?int $memberId = null): array
    {
        if ($at < 1 || $afterId < 0 || $limit < 1 || $limit > 500) {
            $this->reject('Invalid renewal batch parameters.');
        }

        $rows = DB::table('access_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->when($memberId !== null, fn ($query) => $query->where('m.user_id', $memberId))
            ->where('m.id', '>', $afterId)->where('m.source_type', 'manual')
            ->where('m.price_kind', 'free')->where('m.status', 'active')->where('m.auto_renew', true)
            ->where('m.is_trial', false)->whereNotNull('m.starts_at')->whereNotNull('m.ends_at')
            ->where('m.renewal_duration_seconds', '>', 0)->where('m.ends_at', '<=', $at)
            ->where('u.is_admin', false)->whereNull('u.disabled_at')->whereNull('u.self_paused_at')->whereNull('u.inactive_paused_at')
            ->orderBy('m.id')->limit($limit)->get(['m.user_id', 'm.id', 'm.version', 'm.ends_at']);

        return $rows->map(static fn (stdClass $row): array => [
            'member_id' => (int) $row->user_id, 'membership_id' => (int) $row->id,
            'version' => (int) $row->version, 'due_at' => (int) $row->ends_at,
        ])->all();
    }

    /**
     * Internal shadow processor. Every candidate is rechecked under the member lock.
     *
     * @param  list<array{member_id: int, membership_id: int, version: int, due_at: int}>  $candidates
     * @return list<array{membership_id: int, status: string, version: ?int}>
     */
    public function processCandidates(array $candidates): array
    {
        if (count($candidates) > 500) {
            $this->reject('Renewal batch exceeds its limit.');
        }

        $results = [];
        foreach ($candidates as $candidate) {
            try {
                $version = $this->renewDue($candidate['member_id'], $candidate['membership_id'], $candidate['version']);
                $results[] = ['membership_id' => $candidate['membership_id'], 'status' => 'recorded', 'version' => $version];
            } catch (ModelNotFoundException|ValidationException $exception) {
                $results[] = ['membership_id' => $candidate['membership_id'], 'status' => 'skipped', 'version' => null];
            }
        }

        return $results;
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
