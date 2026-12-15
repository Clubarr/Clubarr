<?php

namespace App\Services\Access;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Explicit legacy snapshot import and read-only comparison. Never enforces access. */
final class LegacyAccessShadow
{
    public function __construct(private AccessResolver $resolver) {}

    public function import(int $memberId): int
    {
        return DB::transaction(function () use ($memberId): int {
            $member = User::members()->lockForUpdate()->findOrFail($memberId);
            $existing = DB::table('access_memberships')->where('source_type', 'legacy')->where('source_id', (string) $memberId)->first();
            if ($existing !== null) {
                return (int) $existing->id;
            }

            $snapshot = $this->snapshot($member);
            $stamp = now();
            $id = (int) DB::table('access_memberships')->insertGetId([
                'user_id' => $memberId,
                'source_type' => 'legacy',
                'source_id' => (string) $memberId,
                'price_kind' => 'unknown',
                'status' => 'active',
                'starts_at' => null,
                'ends_at' => $snapshot['ends_at'],
                'legacy_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);

            foreach ($snapshot['accounts'] as $account) {
                if ($account['status'] !== AccountStatus::Active->value || ! $account['known']) {
                    continue;
                }
                $libraries = $account['libraries'] ?? [null];
                foreach ($libraries as $library) {
                    DB::table('access_grants')->insert([
                        'access_membership_id' => $id,
                        'media_server_id' => $account['server_id'],
                        'library_id' => $library,
                        'scope_key' => hash('sha256', $library === null ? 'all' : 'library:'.$library),
                        'created_at' => $stamp,
                        'updated_at' => $stamp,
                    ]);
                }
            }

            DB::table('access_events')->insert([
                'user_id' => $memberId,
                'source_type' => 'legacy_import',
                'source_id' => (string) $memberId,
                'kind' => 'snapshot_imported',
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);

            return $id;
        });
    }

    /** Readiness is advisory only; a later transition must lock and recheck all writers. */
    public function compare(int $memberId): array
    {
        return DB::transaction(function () use ($memberId): array {
            $member = User::members()->lockForUpdate()->findOrFail($memberId);
            $snapshot = $this->snapshot($member);
            $stored = DB::table('access_memberships')->where('user_id', $memberId)->where('source_type', 'legacy')->where('source_id', (string) $memberId)->first();
            if ($stored === null) {
                return ['ready' => false, 'blockers' => ['not_imported'], 'accounts' => []];
            }

            $blockers = [];
            try {
                $saved = json_decode((string) $stored->legacy_snapshot, true, 512, JSON_THROW_ON_ERROR);
                if ($this->canonical($saved) !== $this->canonical($snapshot)) {
                    $blockers[] = 'legacy_changed';
                }
                $windows = $this->windows($memberId);
            } catch (JsonException|InvalidArgumentException $exception) {
                return ['ready' => false, 'blockers' => ['invalid_access_data'], 'accounts' => []];
            }

            if ($snapshot['suspended'] || $snapshot['paused']) {
                $blockers[] = 'member_blocked';
            }
            if ($snapshot['accounts'] === []) {
                $blockers[] = 'no_accounts';
            }
            if ($snapshot['ends_at'] !== null && in_array(true, array_column($snapshot['groups'], 'no_end'), true)) {
                $blockers[] = 'unresolved_group_policy';
            }

            $at = now()->getTimestamp();
            $accounts = [];
            $serverIds = array_column($snapshot['accounts'], 'server_id');
            foreach ($windows as $window) {
                if (! in_array($window->serverId, $serverIds, true)) {
                    $blockers[] = 'unmapped_server';
                }
            }
            foreach ($snapshot['accounts'] as $account) {
                $serverId = $account['server_id'];
                $reason = null;
                if ($snapshot['suspended'] || $snapshot['paused']) {
                    $reason = 'member_blocked';
                } elseif ($account['status'] !== AccountStatus::Active->value || $account['paused']) {
                    $reason = 'account_blocked';
                } elseif (! $account['known'] || ! $account['identity_known'] || ! $account['server_enabled']) {
                    $reason = 'unknown_account_scope';
                } elseif ($account['libraries'] === []) {
                    $reason = 'empty_active_scope';
                }
                if ($reason !== null) {
                    $blockers[] = $reason;
                }

                // Preserve the model's strict-past boundary; the new resolver is half-open.
                $legacyActive = $reason === null && ($snapshot['ends_at'] === null || $snapshot['ends_at'] >= $at);
                $legacy = [
                    'all' => $legacyActive && $account['libraries'] === null,
                    'libraries' => $legacyActive ? ($account['libraries'] ?? []) : [],
                    'excluded' => [],
                ];
                $resolved = $this->resolver->resolve($serverId, $windows, $at, $reason);
                $matches = $reason === null && $legacy === array_intersect_key($resolved, $legacy);
                if (! $matches) {
                    $blockers[] = 'scope_mismatch';
                }
                if ($snapshot['ends_at'] !== null && $snapshot['ends_at'] <= $at && $account['status'] === AccountStatus::Active->value) {
                    $blockers[] = 'expired_active_account';
                }
                $accounts[] = ['server_id' => $serverId, 'legacy' => $legacy, 'resolved' => $resolved, 'matches' => $matches];
            }

            return ['ready' => $blockers === [], 'blockers' => array_values(array_unique($blockers)), 'accounts' => $accounts];
        });
    }

    /** Local revision evidence, not a remote verification or an execution lock. */
    public function reviewRevision(User $member, array $assessment): string
    {
        $memberships = DB::table('access_memberships')->where('user_id', $member->id)->orderBy('id')->get([
            'id', 'source_type', 'source_id', 'status', 'starts_at', 'ends_at', 'version', 'legacy_snapshot',
        ])->all();
        $grants = DB::table('access_grants as g')->join('access_memberships as m', 'g.access_membership_id', '=', 'm.id')
            ->where('m.user_id', $member->id)->orderBy('g.id')->get([
                'g.id', 'g.access_membership_id', 'g.media_server_id', 'g.library_id',
            ])->all();
        $exceptions = DB::table('access_exceptions')->where('user_id', $member->id)->orderBy('id')->get([
            'id', 'media_server_id', 'library_id', 'effect', 'starts_at', 'ends_at', 'revoked_at', 'version',
        ])->all();

        return hash('sha256', json_encode([
            'format' => 2,
            'member' => $member->id,
            'legacy' => $this->snapshot($member),
            'memberships' => $memberships,
            'grants' => $grants,
            'exceptions' => $exceptions,
            'assessment' => $assessment,
        ], JSON_THROW_ON_ERROR));
    }

    private function snapshot(User $member): array
    {
        $accounts = [];
        foreach ($member->serverAccounts()->with('mediaServer')->orderBy('media_server_id')->get() as $account) {
            $libraries = $account->library_ids;
            // A null item would otherwise become an all-library grant on import.
            $valid = $libraries === null
                ? $account->getRawOriginal('library_ids') === null
                : is_array($libraries) && array_is_list($libraries)
                    && array_filter($libraries, static fn ($id) => ! is_string($id) || trim($id) === '') === [];
            if (! $valid) {
                $libraries = [];
            } elseif ($libraries !== null) {
                $libraries = array_values(array_unique($libraries));
                sort($libraries, SORT_STRING);
            }
            $accounts[] = [
                'server_id' => $account->media_server_id,
                'account_id' => $account->id,
                'status' => $account->status->value,
                'known' => $valid && $account->knowsLibraryAccess(),
                'libraries' => $libraries,
                'paused' => $account->inactive_paused_at !== null,
                'identity_known' => filled($account->remote_id) || filled($account->remote_username),
                'identity_hash' => hash('sha256', json_encode([
                    $account->remote_id, $account->remote_username, $account->mediaServer->type->value,
                    $account->mediaServer->url, $account->mediaServer->setting('machine_id'),
                ], JSON_THROW_ON_ERROR)),
                'server_enabled' => $account->mediaServer->is_enabled,
            ];
        }
        $groups = [];
        foreach ($member->groups()->orderBy('member_groups.id')->get() as $group) {
            $groups[] = ['id' => $group->id, 'no_end' => $group->no_end];
        }

        return [
            'ends_at' => $member->access_expires_at?->getTimestamp(),
            'suspended' => $member->disabled_at !== null,
            'paused' => $member->self_paused_at !== null || $member->inactive_paused_at !== null,
            'groups' => $groups,
            'accounts' => $accounts,
        ];
    }

    /** @return list<AccessWindow> */
    private function windows(int $memberId): array
    {
        $windows = [];
        $grants = DB::table('access_grants as g')->join('access_memberships as m', 'g.access_membership_id', '=', 'm.id')
            ->where('m.user_id', $memberId)->where('m.status', 'active')
            ->get(['g.media_server_id', 'g.library_id', 'm.starts_at', 'm.ends_at']);
        foreach ($grants as $grant) {
            $windows[] = new AccessWindow((int) $grant->media_server_id, $grant->library_id, 'allow',
                $grant->starts_at === null ? null : (int) $grant->starts_at, $grant->ends_at === null ? null : (int) $grant->ends_at);
        }
        foreach (DB::table('access_exceptions')->where('user_id', $memberId)->whereNull('revoked_at')->get() as $exception) {
            $windows[] = new AccessWindow((int) $exception->media_server_id, $exception->library_id, $exception->effect,
                (int) $exception->starts_at, $exception->ends_at === null ? null : (int) $exception->ends_at);
        }

        return $windows;
    }

    /** Canonicalize JSON object ordering without loose comparisons of external library IDs. */
    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => $this->canonical($item), $value);
    }
}
