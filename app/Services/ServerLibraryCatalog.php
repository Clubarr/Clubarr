<?php

namespace App\Services;

use App\MediaServers\Contracts\ChangesLibraries;
use App\Models\Invitation;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Health\Heartbeats;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Support\Carbon;

/** Stored selections only: no live permission checks, no grants or repairs. */
final class ServerLibraryCatalog
{
    /** @return array<string, mixed> */
    public function for(User $admin, MediaServer $server, string $search, string $kind, ?int $libraryId): array
    {
        $libraries = $server->libraries()->get(['id', 'external_id', 'name', 'kind']);
        $known = $libraries->pluck('external_id')->all();
        $selected = $libraryId === null ? null : $libraries->firstWhere('id', $libraryId);
        abort_if($libraryId !== null && $selected === null, 404);
        $canViewMembers = AdminRole::can($admin, Permission::MEMBERS_VIEW);
        $canViewInvitations = AdminRole::can($admin, Permission::INVITATIONS);
        $accountCounts = ['accounts' => 0, 'all' => 0, 'restricted' => 0, 'unknown' => 0, 'accountMissing' => 0];
        $accountScopes = [];
        $accountPreview = [];
        $accountIssues = [];
        foreach ($server->accounts()->select(['id', 'user_id', 'status', 'remote_username', 'library_ids', 'library_access_known', 'invitation_id'])->lazyById(200) as $account) {
            $accountCounts['accounts']++;
            if (! $account->knowsLibraryAccess()) {
                $accountCounts['unknown']++;

                continue;
            }
            $ids = $account->library_ids;
            if ($ids === null) {
                $accountCounts['all']++;
            } else {
                $accountCounts['restricted']++;
                foreach (array_unique($ids) as $id) {
                    $accountScopes[$id] = ($accountScopes[$id] ?? 0) + 1;
                }
            }
            $missing = $ids === null ? 0 : count(array_diff(array_unique($ids), $known));
            if ($missing > 0) {
                $accountCounts['accountMissing']++;
                if ($canViewMembers && count($accountIssues) < 25) {
                    $accountIssues[$account->id] = $missing;
                }
            }
            if ($canViewMembers && $selected !== null && ($ids === null || in_array($selected->external_id, $ids, true)) && count($accountPreview) < 25) {
                $accountPreview[$account->id] = $missing;
            }
        }

        $invitationCounts = null;
        $invitationScopes = [];
        $invitationPreview = [];
        $invitationIssues = [];
        if ($canViewInvitations) {
            $invitationCounts = ['total' => 0, 'all' => 0, 'restricted' => 0, 'missing' => 0];
            // Include reusable templates and outstanding links, not revoked, expired or spent links.
            $invitations = $server->invitations()->whereNull('revoked_at')
                ->where(fn ($query) => $query->where('is_template', true)->orWhere(fn ($links) => $links
                    ->where(fn ($expiry) => $expiry->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->where(fn ($uses) => $uses->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))))
                ->orderBy('invitations.id')->get(['invitations.id', 'label', 'is_template', 'awaiting_approval']);
            foreach ($invitations as $invitation) {
                $invitationCounts['total']++;
                $ids = Invitation::libraryIds($invitation->pivot->library_ids ?? null);
                if ($ids === null) {
                    $invitationCounts['all']++;
                } else {
                    $invitationCounts['restricted']++;
                    foreach (array_unique($ids) as $id) {
                        $invitationScopes[$id] = ($invitationScopes[$id] ?? 0) + 1;
                    }
                }
                $missing = $ids === null ? 0 : count(array_diff(array_unique($ids), $known));
                $row = [
                    'id' => $invitation->id, 'name' => $invitation->label ?: 'Invitation #'.$invitation->id,
                    'kind' => $invitation->is_template ? 'template' : ($invitation->awaiting_approval ? 'awaiting' : 'link'),
                    'scope' => $ids === null ? 'all' : 'restricted', 'missing' => $missing,
                    'url' => route('filament.admin.studio.invitations.detail', $invitation),
                ];
                if ($missing > 0) {
                    $invitationCounts['missing']++;
                    if (count($invitationIssues) < 25) {
                        $invitationIssues[] = $row;
                    }
                }
                if ($selected !== null && ($ids === null || in_array($selected->external_id, $ids, true)) && count($invitationPreview) < 25) {
                    $invitationPreview[] = $row;
                }
            }
        }

        $kinds = $libraries->pluck('kind')->filter()->unique()->sort()->values()->all();
        $kind = in_array($kind, $kinds, true) ? $kind : '';
        $records = $server->libraries()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($kind !== '', fn ($query) => $query->where('kind', $kind))
            ->orderBy('id')->paginate(25)->withQueryString()->through(fn (Library $library) => [
                'id' => $library->id, 'name' => $library->name, 'kind' => $library->kind,
                'accountScopes' => $accountCounts['all'] + ($accountScopes[$library->external_id] ?? 0),
                'invitationScopes' => $invitationCounts === null ? null : $invitationCounts['all'] + ($invitationScopes[$library->external_id] ?? 0),
                'detailUrl' => route('filament.admin.studio.servers.libraries', ['server' => $server->id, 'library' => $library->id]),
            ]);
        $lastSync = Heartbeats::last('libraries:'.$server->id);

        return [
            'counts' => ['libraries' => $libraries->count()] + $accountCounts,
            'invitationCounts' => $invitationCounts,
            'records' => $records, 'kinds' => $kinds, 'kind' => $kind, 'search' => $search,
            'canChangeLibraries' => $server->type->can(ChangesLibraries::class),
            'lastSync' => $lastSync === null ? null : Carbon::createFromTimestamp($lastSync)->toIso8601String(),
            'syncDiagnostics' => ServerSync::diagnostics($server)['libraries'],
            'selected' => $selected === null ? null : [
                'id' => $selected->id, 'name' => $selected->name,
                'accountScopes' => $accountCounts['all'] + ($accountScopes[$selected->external_id] ?? 0),
                'invitationScopes' => $invitationCounts === null ? null : $invitationCounts['all'] + ($invitationScopes[$selected->external_id] ?? 0),
                'accounts' => $canViewMembers ? $this->accountRows($admin, $server, $accountPreview) : null,
                'invitations' => $canViewInvitations ? $invitationPreview : null,
            ],
            'issues' => [
                'accounts' => $canViewMembers ? $this->accountRows($admin, $server, $accountIssues) : null,
                'invitations' => $canViewInvitations ? $invitationIssues : null,
            ],
        ];
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<array<string, mixed>>
     */
    private function accountRows(User $admin, MediaServer $server, array $ids): array
    {
        return $server->accounts()->whereIn('id', array_keys($ids))
            ->when(! AdminRole::full($admin), fn ($query) => $query->whereHas('user', fn ($user) => $user->where('is_admin', false)))
            ->with('user:id,name,is_admin,admin_role')->orderBy('id')->get()->map(fn (ServerAccount $account) => [
                'id' => $account->id, 'name' => $account->user->name,
                'scope' => $account->library_ids === null ? 'all' : 'restricted',
                'status' => $account->status->value, 'missing' => $ids[$account->id],
                'url' => AdminRole::mayHandle($admin, $account->user, change: false)
                    ? route('filament.admin.studio.members.detail', $account->user).'#server-account-'.$account->id : null,
            ])->all();
    }
}
