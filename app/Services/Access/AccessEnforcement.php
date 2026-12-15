<?php

namespace App\Services\Access;

use App\Enums\AccountStatus;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\MemberAccountProtection;
use App\Services\MemberRequests;
use App\Support\MemberNotifications;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** The member state is the durable work item. No network I/O under database locks. */
final class AccessEnforcement
{
    public function __construct(
        private AccessCoordinator $coordinator,
        private AccessManager $access,
        private AccessRenewalRules $renewals,
        private LegacyAccessShadow $shadow,
        private AccessResolver $resolver,
        private AccessReconciliationPlan $planner,
        private MemberAccountProtection $protection,
    ) {}

    /** A legacy stop remains a stop even when a grant is renewed later. */
    public function hold(int $id, ?int $accountId, string $reason): array
    {
        $version = DB::transaction(function () use ($id, $accountId, $reason): int {
            $member = $this->coordinator->requireMember($id);
            $state = DB::table('access_member_states')->where('user_id', $id)->where('authority', 'engine')->lockForUpdate()->firstOrFail();
            $ids = $member->serverAccounts()->when($accountId !== null, fn ($q) => $q->whereKey($accountId))->pluck('id');
            DB::table('access_account_states')->whereIn('server_account_id', $ids)->update(['manual_hold' => true, 'retry_at' => null, 'attempts' => 0]);
            Audit::log('member.access_hold', $member, ['reason' => $reason, 'account' => $accountId]);
            DB::table('access_member_states')->where('user_id', $id)->update(['due_at' => now()->getTimestamp(), 'failures' => 0]);

            return (int) $state->version;
        });

        $confirmed = $this->run($id, $version);

        return $confirmed ? [] : ['Access hold recorded. Remote confirmation outstanding.'];
    }

    /** Quiesce the old worker before explicitly fencing an interrupted version. */
    public function retry(int $id, ?int $interrupted): int
    {
        return DB::transaction(function () use ($id, $interrupted): int {
            $member = $this->coordinator->requireMember($id);
            $query = DB::table('access_member_states')->where('user_id', $id)->where('authority', 'engine');
            $state = (clone $query)->lockForUpdate()->firstOrFail();
            if ($interrupted !== null ? ($state->claimed_at === null || (int) $state->version !== $interrupted
                || (int) $state->claimed_at > now()->getTimestamp() - 1800) : $state->claimed_at !== null) {
                throw new RuntimeException('An active or mismatched claim cannot be retried.');
            }

            $next = (int) $state->version + 1;
            $query->update(['version' => $next, 'claimed_at' => null, 'failures' => 0, 'due_at' => now()->getTimestamp()]);
            DB::table('access_account_states')->whereIn('server_account_id', $member->serverAccounts()->select('id'))
                ->update(['attempts' => 0, 'retry_at' => null]);
            Audit::log('member.access_retry', $member, ['version' => $next, 'interrupted' => $interrupted]);

            return $next;
        });
    }

    /** Duplicate, late and overlapping deliveries cannot own the same version. */
    public function run(int $id, int $version): bool
    {
        if (config('clubarr.access_engine') !== true) {
            return false;
        }
        $claimed = DB::transaction(function () use ($id, $version): bool {
            $member = $this->coordinator->findMember($id);
            if ($member === null) {
                return false;
            }
            $claim = $this->state($id, $version)->whereNull('claimed_at')->where('due_at', '<=', now()->getTimestamp());
            if ((clone $claim)->lockForUpdate()->first() === null) {
                return false;
            }
            if (! $this->blocked($member)) {
                $at = now()->getTimestamp();
                $after = 0;
                do {
                    $due = $this->renewals->dueCandidates($at, $after, 100, $id);
                    foreach ($due as $candidate) {
                        $after = $candidate['membership_id'];
                        $this->renewals->renewDue($id, $after, $candidate['version']);
                    }
                } while (count($due) === 100);
            }

            return $claim->update(['claimed_at' => now()->getTimestamp(), 'due_at' => null]) === 1;
        });
        if (! $claimed) {
            return false;
        }

        $failed = false;
        $mappingFailure = false;
        try {
            $member = User::findOrFail($id);
            $accounts = $member->serverAccounts()->with('mediaServer')->get();
            if ($accounts->isEmpty() || $member->extraUsers()->exists()) {
                throw new RuntimeException('Managed account mapping changed.');
            }
            foreach ($accounts as $account) {
                $row = DB::table('access_account_states')->where('server_account_id', $account->id);
                $state = (clone $row)->firstOrFail();
                if ($state->attempts >= 5 || $state->retry_at > now()->getTimestamp()) {
                    continue;
                }
                try {
                    $this->reconcile($member, $account, $version);
                } catch (Throwable $error) {
                    $failed = true;
                    $attempt = (int) $state->attempts + 1;
                    $row->update(['attempts' => $attempt, 'retry_at' => now()->getTimestamp() + 60 * (1 << $attempt)]);
                    if ($attempt === 5) {
                        Audit::log('member.access_review_required', $member, ['account' => $account->id, 'version' => $version]);
                    }
                    report($error);
                }
            }
        } catch (Throwable $error) {
            $mappingFailure = true;
            report($error);
        }

        DB::transaction(function () use ($id, $version, $mappingFailure, $failed): void {
            $member = $this->coordinator->requireMember($id);
            $state = $this->state($id, $version)->lockForUpdate()->firstOrFail();
            $attempt = $mappingFailure ? (int) $state->failures + 1 : 0;
            $due = now()->getTimestamp() + 60 * (1 << min($attempt, 5));
            if (! $mappingFailure && ! $failed) {
                // A manual stop arriving during dispatch must wake the worker immediately.
                $due = $state->due_at !== null ? now()->getTimestamp() : $this->nextDue($member, (int) $state->claimed_at);
            }
            if ($attempt >= 5) {
                Audit::log('member.access_review_required', $member, ['version' => $version]);
                $due = null;
            }
            $this->state($id, $version)->update(['version' => $version + 1, 'claimed_at' => null,
                'due_at' => $due, 'failures' => $attempt, 'updated_at' => now()]);
        });

        return ! $failed && ! $mappingFailure;
    }

    private function nextDue(User $member, int $started): int
    {
        $due = $started + 900;
        $retry = DB::table('access_account_states')->whereIn('server_account_id', $member->serverAccounts()->select('id'))
            ->where('attempts', '<', 5)->min('retry_at');
        if ($retry !== null) {
            $due = min($due, (int) $retry);
        }
        foreach ($this->shadow->windows($member->id) as $window) {
            foreach ([$window->startsAt, $window->endsAt] as $at) {
                if ($at !== null && $at > $started) {
                    $due = min($due, $at);
                }
            }
        }

        return $due;
    }

    private function state(int $id, int $version): Builder
    {
        return DB::table('access_member_states')->where('user_id', $id)->where('authority', 'engine')->where('version', $version);
    }

    private function blocked(User $member): bool
    {
        return $member->disabled_at !== null || $member->inactive_paused_at !== null
            || $member->self_paused_at !== null || $this->protection->pending($member);
    }

    private function desired(User $member, ServerAccount $account, bool $hold): array
    {
        $windows = $this->shadow->windows($member->id);
        $blocked = $hold || $this->blocked($member) || $account->inactive_paused_at !== null;

        return $this->resolver->resolve($account->media_server_id, $windows, now()->getTimestamp(), $blocked ? 'denied' : null);
    }

    private function reconcile(User $member, ServerAccount $account, int $version): void
    {
        $row = DB::table('access_account_states')->where('server_account_id', $account->id);
        $saved = (clone $row)->firstOrFail();
        $proof = json_decode($saved->verified, true, flags: JSON_THROW_ON_ERROR);
        $before = $this->access->verifiedAccess($account, $proof['system']);
        $local = $account->library_ids;
        if ($local !== null) {
            sort($local, SORT_STRING);
        }
        if ($account->status === AccountStatus::Pending || ! $account->knowsLibraryAccess()
            || ($account->status === AccountStatus::Active) !== $before['enabled'] || $local !== $before['libraries']
            || array_replace($before, $proof) !== $before || count($proof) !== count($before)) {
            throw new RuntimeException('Observed policy or identity drift. Manual review required.');
        }

        $desired = $this->desired($member, $account, (bool) $saved->manual_hold);
        $plan = $this->planner->forAccount($account->status, true, $local, $desired, true, $before['catalogue'],
            engineClosed: ! $before['enabled'] && ! $saved->manual_hold && $saved->applied_version !== null, atomicRestore: true);
        if ($plan['action'] === 'manual_review') {
            throw new RuntimeException('Access plan blocked by '.$plan['reason']);
        }
        $after = $before;
        if ($plan['action'] !== 'none') {
            $after['enabled'] = $plan['action'] !== 'disable';
            if ($after['enabled']) {
                $after['libraries'] = $plan['libraries'];
            }
        }
        $authorize = function () use ($member, $account, $version, $row, $desired): void {
            DB::transaction(function () use ($member, $account, $version, $row, $desired): void {
                $fresh = $this->coordinator->requireMember($member->id);
                $hold = (bool) (clone $row)->value('manual_hold');
                if (! $this->state($member->id, $version)->whereNotNull('claimed_at')->exists()
                    || $fresh->extraUsers()->exists() || $this->desired($fresh, $account->fresh(), $hold) !== $desired) {
                    throw new RuntimeException('Stale access dispatch.');
                }
                (clone $row)->update(['desired_version' => $version, 'desired_scope' => json_encode($desired, JSON_THROW_ON_ERROR)]);
            });
        };
        if ($before !== $after) {
            $this->access->applyVerifiedAccess($account, $before, $after, $authorize);
        } else {
            $authorize();
        }

        $lost = DB::transaction(function () use ($member, $account, $version, $before, $after, $row): array {
            $this->coordinator->requireMember($member->id);
            if (! $this->state($member->id, $version)->whereNotNull('claimed_at')->exists()) {
                throw new RuntimeException('Access version changed.');
            }
            (clone $row)->update(['attempts' => 0, 'retry_at' => null, 'verified' => json_encode($after, JSON_THROW_ON_ERROR), 'applied_version' => $version, 'updated_at' => now()]);
            if ($before === $after) {
                return [];
            }
            $account->forceFill(['status' => $after['enabled'] ? AccountStatus::Active : AccountStatus::Disabled,
                'library_ids' => $after['libraries'], 'library_access_known' => true])->saveQuietly();
            $lost = array_values(array_diff($before['enabled'] ? ($before['libraries'] ?? $before['catalogue']) : [],
                $after['enabled'] ? ($after['libraries'] ?? $after['catalogue']) : []));
            DB::table('access_events')->insert(['user_id' => $member->id, 'source_type' => 'enforcement',
                'source_id' => $account->id.':'.$version, 'kind' => 'access_verified',
                'details' => json_encode(['lost' => $lost, 'enabled' => $after['enabled']], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now()]);

            return $lost;
        });
        if ($lost !== []) {
            MemberRequests::tell($member, __('Library access changed'),
                __('Access ended on :server for library IDs :ids.', ['server' => $account->mediaServer->name, 'ids' => implode(', ', $lost)]),
                MemberNotifications::MEMBERSHIP);
        }
    }
}
