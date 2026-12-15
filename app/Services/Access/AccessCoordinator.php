<?php

namespace App\Services\Access;

use App\Enums\AccountStatus;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/** Serialize authority, rule changes and dispatch on the same member row. */
final class AccessCoordinator
{
    public static function managed(int $memberId): bool
    {
        return DB::table('access_member_states')->where('user_id', $memberId)->where('authority', '!=', 'legacy')->exists();
    }

    /** Intersect confirmed local access with the current grants, including during retries. */
    public function active(User $member): bool
    {
        if ($member->disabled_at !== null || $member->self_paused_at !== null || $member->inactive_paused_at !== null) {
            return false;
        }
        $windows = app(LegacyAccessShadow::class)->windows($member->id);
        $resolver = app(AccessResolver::class);
        $rows = DB::table('access_account_states as s')->join('server_accounts as a', 's.server_account_id', '=', 'a.id')
            ->where('a.user_id', $member->id)->where('a.status', AccountStatus::Active->value)->whereNull('a.inactive_paused_at')
            ->where('s.manual_hold', false)->whereNotNull('s.verified')->get(['s.verified', 'a.media_server_id']);
        foreach ($rows as $row) {
            $saved = json_decode($row->verified, true, flags: JSON_THROW_ON_ERROR);
            $scope = $resolver->resolve((int) $row->media_server_id, $windows, now()->getTimestamp());
            $wanted = $scope['all'] ? array_diff($saved['catalogue'], $scope['excluded']) : $scope['libraries'];
            if ($saved['enabled'] && array_intersect($wanted, $saved['libraries'] ?? $saved['catalogue']) !== []) {
                return true;
            }
        }

        return false;
    }

    public static function legacy(int $memberId): void
    {
        if (self::managed($memberId)) {
            throw ValidationException::withMessages(['access' => 'This member is managed by Access Engine.']);
        }
    }

    /** Called inside the rule transaction. A claimed version owns the dispatch until completion. */
    public function invalidate(int $memberId): void
    {
        $this->requireTransaction();
        $state = DB::table('access_member_states')->where('user_id', $memberId)->where('authority', 'engine');
        if ((clone $state)->whereNotNull('claimed_at')->exists()) {
            throw ValidationException::withMessages(['access' => 'Access is being reconciled. Retry after completion.']);
        }
        $state->update(['version' => DB::raw('version + 1'), 'due_at' => now()->getTimestamp(), 'failures' => 0]);
    }

    public function findMember(int $memberId): ?User
    {
        $this->requireTransaction();

        return User::members()->lockForUpdate()->find($memberId);
    }

    public function requireMember(int $memberId): User
    {
        return $this->findMember($memberId) ?? throw (new ModelNotFoundException)->setModel(User::class, [$memberId]);
    }

    /** Caller holds the member lock; null is explicit all, [] is no grant. */
    public function appendGrants(User $member, int $membershipId, int $serverId, ?array $libraries, DateTimeInterface $stamp): void
    {
        $this->requireTransaction();

        if ($libraries !== null) {
            if (! array_is_list($libraries)) {
                throw new InvalidArgumentException('Invalid library scope.');
            }
            foreach ($libraries as $library) {
                if (! is_string($library) || trim($library) === '' || strlen($library) > 255) {
                    throw new InvalidArgumentException('Invalid library identifier.');
                }
            }
            $libraries = array_values(array_unique($libraries));
            sort($libraries, SORT_STRING);
        }

        if (! DB::table('access_memberships')->where('id', $membershipId)->where('user_id', $member->id)->exists()
            || ! $member->serverAccounts()->where('media_server_id', $serverId)->exists()) {
            throw new InvalidArgumentException('Membership or server does not belong to this member.');
        }

        foreach ($libraries ?? [null] as $library) {
            DB::table('access_grants')->insert([
                'access_membership_id' => $membershipId,
                'media_server_id' => $serverId,
                'library_id' => $library,
                'scope_key' => hash('sha256', $library === null ? 'all' : 'library:'.$library),
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Access coordination requires a database transaction.');
        }
    }
}
