<?php

namespace App\Services\Access;

use App\MediaServers\Contracts\ChangesLibraries;
use Illuminate\Support\Facades\DB;

/**
 * An operator-facing local assessment, not an execution plan.
 * A stored catalogue is not proof of the live remote library set.
 */
final class AccessReconciliationPreview
{
    public function __construct(private LegacyAccessShadow $shadow, private AccessReconciliationPlan $planner, private AccessCoordinator $coordinator) {}

    public function forMember(int $memberId): array
    {
        return DB::transaction(function () use ($memberId): array {
            $member = $this->coordinator->requireMember($memberId);
            $comparison = $this->shadow->compare($memberId);
            $accounts = $member->serverAccounts()->with('mediaServer')->get()->keyBy('media_server_id');
            $rows = [];
            // A proposed difference is expected; all other blockers require investigation.
            $blocked = array_diff($comparison['blockers'], ['scope_mismatch']) !== [];
            foreach ($comparison['accounts'] as $row) {
                $account = $accounts->get($row['server_id']);
                if ($blocked || $account === null) {
                    $plan = ['action' => 'manual_review', 'libraries' => null, 'reason' => 'comparison_blocked'];
                } elseif (blank($account->remote_id)) {
                    $plan = ['action' => 'manual_review', 'libraries' => null, 'reason' => 'remote_identity_unverified'];
                } else {
                    $plan = $this->planner->forAccount(
                        $account->status,
                        $account->knowsLibraryAccess(),
                        $account->library_ids,
                        $row['resolved'],
                        $account->mediaServer->type->can(ChangesLibraries::class),
                        verifiedCatalogue: null,
                        engineClosed: false,
                        protected: ! $account->mediaServer->is_enabled || $account->inactive_paused_at !== null,
                    );
                }
                $rows[] = ['server_id' => $row['server_id'], 'comparison' => $row, 'plan' => $plan];
            }

            $assessment = [
                'activation_allowed' => false,
                'mode' => 'advisory_only',
                'blockers' => $comparison['blockers'],
                'activation_blockers' => ['legacy_writer_transition_not_implemented', 'remote_state_not_verified', 'upgrade_rollback_drill_required'],
                'accounts' => $rows,
            ];

            return $assessment + ['revision' => $this->shadow->reviewRevision($member, $assessment)];
        });
    }
}
