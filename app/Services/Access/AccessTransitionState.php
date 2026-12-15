<?php

namespace App\Services\Access;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Versioned local review evidence only. Never dispatches or authorizes server changes. */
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

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['access' => $message]);
    }
}
