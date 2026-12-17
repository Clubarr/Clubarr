<?php

namespace App\Services\Access;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\MemberAccountProtection;
use App\Support\AdminRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Checkpoint locally first. Authority changes require independent live evidence. */
final class AccessTransitionState
{
    public function __construct(private AccessCoordinator $coordinator, private AccessReconciliationPreview $preview) {}

    /** @return array{authority: string, version: int, revision: string, activation_allowed: bool} */
    public function checkpoint(int $memberId, string $expectedRevision): array
    {
        if (preg_match('/\A[0-9a-f]{64}\z/', $expectedRevision) !== 1) {
            $this->reject('A valid review revision is required.');
        }

        return DB::transaction(function () use ($memberId, $expectedRevision): array {
            $member = $this->coordinator->requireMember($memberId);
            $assessment = $this->preview->forMember($memberId);
            if (! hash_equals($assessment['revision'], $expectedRevision)) {
                $this->reject('The review is stale. Generate a fresh assessment.');
            }
            if ($assessment['blockers'] !== [] || $assessment['accounts'] === []) {
                $this->reject('The review has unresolved access differences or blockers.');
            }

            $accounts = $member->serverAccounts()->get()->keyBy('media_server_id');
            if ($accounts->count() !== count($assessment['accounts'])) {
                $this->reject('Account mapping has changed.');
            }

            $desired = [];
            foreach ($assessment['accounts'] as $row) {
                $account = $accounts->get($row['server_id']);
                if ($account === null || ! $row['comparison']['matches'] || $row['plan']['action'] !== 'none') {
                    $this->reject('Only matching local account reviews can be checkpointed.');
                }
                $desired[$account->id] = json_encode(array_intersect_key(
                    $row['comparison']['resolved'], array_flip(['all', 'libraries', 'excluded'])
                ), JSON_THROW_ON_ERROR);
            }

            $stored = DB::table('access_member_states')->where('user_id', $memberId)->first();
            if (($stored !== null && $stored->authority !== 'legacy')
                || DB::table('access_account_states')->whereIn('server_account_id', array_keys($desired))->whereNotNull('applied_version')->exists()) {
                $this->reject('Existing applied authority cannot be overwritten by a local review.');
            }

            $version = $stored === null ? 1 : (int) $stored->version;
            if ($stored === null || ! hash_equals((string) $stored->revision, $expectedRevision)) {
                $version = $stored === null ? 1 : $version + 1;
                $stamp = now();
                DB::table('access_member_states')->upsert([[
                    'user_id' => $memberId, 'authority' => 'legacy', 'version' => $version,
                    'revision' => $expectedRevision, 'created_at' => $stamp, 'updated_at' => $stamp,
                ]], ['user_id'], ['version', 'revision', 'updated_at']);

                $rows = [];
                foreach ($desired as $accountId => $scope) {
                    $rows[] = [
                        'server_account_id' => $accountId, 'desired_version' => $version,
                        'desired_scope' => $scope, 'applied_version' => null,
                        'created_at' => $stamp, 'updated_at' => $stamp,
                    ];
                }
                DB::table('access_account_states')->upsert($rows, ['server_account_id'], ['desired_version', 'desired_scope', 'updated_at']);
            }

            return ['authority' => 'legacy', 'version' => $version, 'revision' => $expectedRevision, 'activation_allowed' => false];
        });
    }

    /** Operator supplies independently obtained server IDs keyed by local server ID. */
    public function activate(int $memberId, string $revision, array $pins, bool $rollback = false, ?int $actorId = null): void
    {
        if (! $rollback && config('clubarr.access_engine') !== true) {
            $this->reject('Access Engine is off.');
        }
        $member = User::members()->findOrFail($memberId);
        $accounts = $member->serverAccounts()->with('mediaServer')->get();
        if ($accounts->isEmpty() || count($pins) !== $accounts->count()) {
            $this->reject('Pin every linked server.');
        }
        $evidence = [];
        foreach ($accounts as $account) {
            $pin = $pins[$account->media_server_id] ?? '';
            if (! is_string($pin) || blank($pin)) {
                $this->reject('Missing server ID.');
            }
            $evidence[$account->id] = app(AccessManager::class)->verifiedAccess($account, $pin);
        }

        DB::transaction(function () use ($memberId, $revision, $evidence, $rollback, $actorId): void {
            if ($actorId !== null) {
                $actor = User::query()->sharedLock()->find($actorId);
                if ($actor === null || ! AdminRole::full($actor)) {
                    $this->reject('Full administrator required.');
                }
            }
            $member = $this->coordinator->requireMember($memberId);
            $state = DB::table('access_member_states')->where('user_id', $memberId)->lockForUpdate()->first();
            $review = $this->preview->forMember($memberId);
            if ($state === null || $state->authority !== ($rollback ? 'engine' : 'legacy') || $state->claimed_at !== null
                || ! hash_equals($review['revision'], $revision) || (! $rollback && ! hash_equals($state->revision, $revision))
                || $review['blockers'] !== [] || $member->extraUsers()->exists() || app(MemberAccountProtection::class)->pending($member)
                || count($review['accounts']) !== count($evidence)) {
                $this->reject('Review, protection or authority changed.');
            }
            if ($rollback && (DB::table('access_memberships')->where('user_id', $memberId)->where('source_type', '!=', 'legacy')
                ->where('status', 'active')->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()->getTimestamp()))->exists()
                || DB::table('access_exceptions')->where('user_id', $memberId)->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()->getTimestamp()))->exists())) {
                $this->reject('Resolve outstanding scoped rules before returning to legacy.');
            }
            $version = (int) $state->version + 1;
            foreach ($member->serverAccounts()->lockForUpdate()->get() as $account) {
                $live = $evidence[$account->id] ?? null;
                $row = DB::table('access_account_states')->where('server_account_id', $account->id);
                $saved = $row->first();
                $ids = $account->library_ids;
                if ($ids !== null) {
                    sort($ids, SORT_STRING);
                }
                if ($saved === null || $saved->manual_hold || $live === null || ! $live['enabled']
                    || $account->status !== AccountStatus::Active || $account->inactive_paused_at !== null
                    || ! $account->knowsLibraryAccess() || $ids !== $live['libraries']
                    || ($rollback && json_decode($saved->verified, true, flags: JSON_THROW_ON_ERROR)['system'] !== $live['system'])) {
                    $this->reject('A remote policy differs from the reviewed account.');
                }
                $row->update(['attempts' => 0, 'retry_at' => null, 'verified' => $rollback ? null : json_encode($live, JSON_THROW_ON_ERROR),
                    'desired_version' => $version, 'applied_version' => $rollback ? null : $version, 'updated_at' => now()]);
            }
            DB::table('access_member_states')->where('user_id', $memberId)->update([
                'authority' => $rollback ? 'legacy' : 'engine', 'version' => $version, 'revision' => $revision,
                'due_at' => $rollback ? null : now()->getTimestamp(), 'failures' => 0, 'updated_at' => now(),
            ]);
            DB::table('access_events')->insert(['user_id' => $memberId, 'source_type' => 'authority',
                'source_id' => $memberId.':'.$version, 'kind' => $rollback ? 'returned_to_legacy' : 'activated',
                'details' => json_encode(['revision' => $revision, 'actor' => $actorId], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['access' => $message]);
    }
}
