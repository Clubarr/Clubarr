<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\MediaServers\Contracts\ChangesLibraries;
use App\MediaServers\Contracts\CreatesUsers;
use App\MediaServers\Contracts\SharesWithPlexAccounts;
use App\MediaServers\Contracts\UsesClaimLinks;
use App\MediaServers\Data\Claim;
use App\MediaServers\Data\PlexIdentity;
use App\MediaServers\Data\RemoteUser;
use App\MediaServers\Drivers\MediaBrowserDriver;
use App\MediaServers\Drivers\SiloDriver;
use App\MediaServers\MediaServerException;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Access\AccessCoordinator;
use App\Services\Access\AccessEnforcement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gives and takes access on the media servers. The only place that changes
 * users on the servers for members, so every change is logged.
 */
class AccessManager
{
    /** Evidence is bound to the local endpoint, remote account and operator-pinned system ID. */
    public function verifiedAccess(ServerAccount $account, string $systemId): array
    {
        $server = $account->mediaServer;
        $driver = $server->driver();
        if (! $server->is_enabled || ! $driver instanceof MediaBrowserDriver || blank($account->remote_id)
            || blank($systemId) || $driver->test(true)->id !== $systemId) {
            throw new MediaServerException('Unverified media server.');
        }
        $catalogue = [];
        foreach ($driver->libraries(true) as $library) {
            if (trim($library->id) === '' || in_array($library->id, $catalogue, true)) {
                throw new MediaServerException('Ambiguous library catalogue.');
            }
            $catalogue[] = $library->id;
        }
        sort($catalogue, SORT_STRING);
        $saved = $server->libraries()->pluck('external_id')->all();
        sort($saved, SORT_STRING);
        $observed = $driver->observedAccess((string) $account->remote_id, true);
        if ($catalogue === [] || $catalogue !== $saved || $observed === null
            || (! $observed['all'] && $observed['libraries'] === []) || array_diff($observed['libraries'], $catalogue) !== []) {
            throw new MediaServerException('Unverified account or catalogue.');
        }

        return [
            'system' => $systemId,
            'binding' => hash('sha256', json_encode([$server->id, $server->type->value, $server->url, $account->remote_id], JSON_THROW_ON_ERROR)),
            'catalogue' => $catalogue,
            'enabled' => $observed['enabled'],
            'libraries' => $observed['all'] ? null : $observed['libraries'],
        ];
    }

    public function applyVerifiedAccess(ServerAccount $account, array $before, array $after, callable $authorize): void
    {
        $driver = $account->mediaServer->driver();
        if (! $driver instanceof MediaBrowserDriver || $driver->test(true)->id !== $before['system']) {
            throw new MediaServerException('Server identity changed.');
        }
        $driver->applyVerifiedPolicy((string) $account->remote_id, [
            'enabled' => $before['enabled'], 'all' => $before['libraries'] === null, 'libraries' => $before['libraries'] ?? [],
        ], $after['enabled'], $after['libraries'], $authorize);
        if ($this->verifiedAccess($account->refresh(), $before['system']) !== $after) {
            throw new MediaServerException('Unconfirmed remote change.');
        }
    }

    /**
     * Makes the member's users on the invitation's servers they don't have
     * yet. All or nothing: if one server fails, what was made is removed
     * again and the error is thrown.
     *
     * @param  array{identity: PlexIdentity, token: string}|null  $plex
     * @param  array<int, RemoteUser>  $linked  server ID => a user they already have there
     * @return list<array{server: MediaServer, remote_id: ?string, username: ?string, status: AccountStatus, libraries: ?array, claim: ?Claim}>
     */
    public function provision(User $user, Invitation $invitation, string $username, ?string $password, ?array $plex, array $linked = []): array
    {
        if ($user->exists) {
            AccessCoordinator::legacy($user->id);
        }
        $made = [];
        $have = $user->exists ? $user->serverAccounts()->pluck('media_server_id')->all() : [];
        try {
            foreach ($invitation->mediaServers as $server) {
                if (! $server->is_enabled || in_array($server->id, $have, true)) {
                    continue;
                }
                $driver = $server->driver();
                $libraries = $invitation->libraryIdsFor($server);
                if (isset($linked[$server->id])) {
                    // A user they already have: checked again, then given the invitation's libraries. Never deleted on undo.
                    $remote = $linked[$server->id];
                    app(ExistingUsers::class)->checkFree($server, $remote);
                    // Record before any mutation so even a partial change is visible on rollback.
                    $made[] = ['server' => $server, 'remote_id' => $remote->id, 'username' => $remote->username, 'status' => AccountStatus::Active, 'libraries' => $libraries, 'claim' => null, 'linked' => true];
                    $driver->enable($remote->id, $remote->username, $libraries);
                    if ($driver instanceof ChangesLibraries) {
                        $driver->setLibraries($remote->id, $libraries);
                    }
                } elseif ($driver instanceof CreatesUsers) {
                    if ($password === null) {
                        throw new MediaServerException(__('A password is needed for :server.', ['server' => $server->name]));
                    }
                    $remote = $driver->createUser($username, $password, $libraries);
                    $made[] = ['server' => $server, 'remote_id' => $remote->id, 'username' => $remote->username, 'status' => AccountStatus::Active, 'libraries' => $libraries, 'claim' => null];
                } elseif ($driver instanceof SharesWithPlexAccounts) {
                    if ($plex === null) {
                        throw new MediaServerException(__('Sign in with Plex first.'));
                    }
                    $remote = $driver->share($plex['identity'], $libraries);
                    $accepted = false;
                    try {
                        // Without a token (the member typed their Plex email), they accept it in Plex.
                        $accepted = $plex['token'] !== '' && $driver->acceptShare($plex['token']);
                    } catch (Throwable $e) {
                        Log::info('Plex share made, but not accepted for the member: '.$e->getMessage());
                    }
                    $made[] = ['server' => $server, 'remote_id' => $remote->id !== '' ? $remote->id : null, 'username' => $remote->username, 'status' => $accepted ? AccountStatus::Active : AccountStatus::Pending, 'libraries' => $libraries, 'claim' => null];
                } elseif ($driver instanceof UsesClaimLinks) {
                    $claim = $driver->createClaim($libraries);
                    $made[] = ['server' => $server, 'remote_id' => null, 'username' => null, 'status' => AccountStatus::Pending, 'libraries' => $libraries, 'claim' => $claim];
                }
            }
        } catch (Throwable $e) {
            $this->undo($made, $invitation);

            throw $e;
        }

        return $made;
    }

    /** Removes users made by provision() when the rest failed. */
    public function undo(array $made, ?Invitation $invitation = null): void
    {
        foreach (array_reverse($made) as $row) {
            if ($row['linked'] ?? false) {
                $this->rollbackIssue($invitation, $row['server'], 'linked_account_review');

                continue;
            }
            if ($row['remote_id'] === null) {
                $this->rollbackIssue($invitation, $row['server'], $row['claim'] !== null ? 'claim_review' : 'remote_identity_unknown');

                continue;
            }
            try {
                $row['server']->driver()->delete($row['remote_id'], (string) $row['username']);
            } catch (Throwable $e) {
                $this->rollbackIssue($invitation, $row['server'], 'delete_failed');
            }
        }
    }

    private function rollbackIssue(?Invitation $invitation, MediaServer $server, string $reason): void
    {
        $meta = ['server_id' => $server->id, 'reason' => $reason];
        Audit::log('invitation.rollback_incomplete', $invitation, $meta);
        Log::warning('Clubarr: invitation rollback requires manual review.', $meta + ['invitation' => $invitation?->id]);
    }

    /** Saves what provision() made as the member's server accounts. */
    public function record(User $user, Invitation $invitation, array $made): void
    {
        AccessCoordinator::legacy($user->id);
        foreach ($made as $row) {
            ServerAccount::create([
                'user_id' => $user->id,
                'media_server_id' => $row['server']->id,
                'invitation_id' => $invitation->id,
                'remote_id' => $row['remote_id'],
                'remote_username' => $row['username'],
                'status' => $row['status'],
                'library_ids' => $row['libraries'],
                'claim_url' => $row['claim']?->url,
                'claim_id' => $row['claim']?->id,
            ]);
        }
    }

    /** Stops the member from watching on every server. Returns the servers that failed. */
    public function disableAll(User $user, string $reason): array
    {
        if (AccessCoordinator::managed($user->id)) {
            return app(AccessEnforcement::class)->hold($user->id, null, $reason);
        }
        $failed = [];
        foreach ($user->serverAccounts()->with('mediaServer')->where('status', AccountStatus::Active)->get() as $account) {
            try {
                if ($account->remote_id !== null) {
                    $account->mediaServer->driver()->disable($account->remote_id, (string) $account->remote_username);
                }
                $account->forceFill(['status' => AccountStatus::Disabled]
                    + ($reason === 'inactivity' ? ['inactive_paused_at' => now()] : []))->save();
                Audit::log('account.disabled', $account, ['server' => $account->mediaServer->name, 'reason' => $reason]);
            } catch (Throwable $e) {
                $failed[] = $account->mediaServer->name.': '.$e->getMessage();
            }
        }

        // Their family's extra users go along.
        array_push($failed, ...app(FamilyUsers::class)->follow($user, 'disable'));

        return $failed;
    }

    /** Lets the member watch again on every server. Returns the servers that failed. */
    public function enableAll(User $user): array
    {
        AccessCoordinator::legacy($user->id);
        if (app(MemberAccountProtection::class)->pending($user)) {
            return [app(MemberAccountProtection::class)->holdReason()];
        }
        $failed = [];
        foreach ($user->serverAccounts()->with('mediaServer')->where('status', AccountStatus::Disabled)->get() as $account) {
            try {
                if ($account->remote_id !== null) {
                    $account->mediaServer->driver()->enable($account->remote_id, (string) $account->remote_username, $account->library_ids);
                }
                $account->forceFill(['status' => AccountStatus::Active, 'inactive_paused_at' => null, 'inactive_warned_at' => null])->save();
                Audit::log('account.enabled', $account, ['server' => $account->mediaServer->name]);
            } catch (Throwable $e) {
                $failed[] = $account->mediaServer->name.': '.$e->getMessage();
            }
        }

        // Their family's extra users go along.
        array_push($failed, ...app(FamilyUsers::class)->follow($user, 'enable'));

        return $failed;
    }

    /** Stops the member watching on one server (their family's users there too). Throws when the server refuses. */
    public function disableOne(ServerAccount $account, string $reason): void
    {
        if (AccessCoordinator::managed($account->user_id)) {
            if (app(AccessEnforcement::class)->hold($account->user_id, $account->id, $reason) !== []) {
                throw new MediaServerException('Access hold pending remote confirmation.');
            }

            return;
        }
        if ($account->status !== AccountStatus::Active) {
            return;
        }
        if ($account->remote_id !== null) {
            $account->mediaServer->driver()->disable($account->remote_id, (string) $account->remote_username);
        }
        $account->forceFill(['status' => AccountStatus::Disabled])->save();
        Audit::log('account.disabled', $account, ['server' => $account->mediaServer->name, 'reason' => $reason]);
        app(FamilyUsers::class)->follow($account->user, 'disable', $account->media_server_id);
    }

    /** Lets the member watch on one server again. Throws when the server refuses. */
    public function enableOne(ServerAccount $account): void
    {
        AccessCoordinator::legacy($account->user_id);
        if (app(MemberAccountProtection::class)->pending($account->user)) {
            throw new MediaServerException(app(MemberAccountProtection::class)->holdReason());
        }
        if ($account->status !== AccountStatus::Disabled) {
            return;
        }
        if ($account->remote_id !== null) {
            $account->mediaServer->driver()->enable($account->remote_id, (string) $account->remote_username, $account->library_ids);
        }
        $account->forceFill(['status' => AccountStatus::Active, 'inactive_paused_at' => null, 'inactive_warned_at' => null])->save();
        Audit::log('account.enabled', $account, ['server' => $account->mediaServer->name]);
        app(FamilyUsers::class)->follow($account->user, 'enable', $account->media_server_id);
    }

    /** @return list<string> */
    public function pauseForInactivity(ServerAccount $account): array
    {
        if (AccessCoordinator::managed($account->user_id)) {
            return app(AccessEnforcement::class)->hold($account->user_id, $account->id, 'inactivity');
        }
        $failed = app(FamilyUsers::class)->follow($account->user, 'disable', $account->media_server_id);
        if ($failed !== []) {
            return $failed;
        }
        try {
            if ($account->remote_id === null) {
                return [__('The media account is not linked.')];
            }
            $account->mediaServer->driver()->disable($account->remote_id, (string) $account->remote_username);
            $account->forceFill(['status' => AccountStatus::Disabled, 'inactive_paused_at' => now()])->save();

            return [];
        } catch (Throwable $error) {
            return [$error->getMessage()];
        }
    }

    public function restoreFromWaitingList(ServerAccount $account): void
    {
        AccessCoordinator::legacy($account->user_id);
        $member = $account->user;
        if (app(MemberAccountProtection::class)->pending($member)) {
            throw new MediaServerException(app(MemberAccountProtection::class)->holdReason());
        }
        if ($account->status !== AccountStatus::Disabled || $account->remote_id === null || ! $account->mediaServer->is_enabled
            || $member->hasAccessExpired() || ($member->disabled_at !== null && $member->inactive_paused_at === null)
            || ($account->inactive_paused_at === null && $member->inactive_paused_at === null)) {
            throw new MediaServerException(__('This inactive account can no longer be restored through this invitation.'));
        }
        $account->mediaServer->driver()->enable($account->remote_id, (string) $account->remote_username, $account->library_ids);
        if ($member->inactive_paused_at !== null) {
            $member->serverAccounts()->where('status', AccountStatus::Disabled)->whereNull('inactive_paused_at')
                ->update(['inactive_paused_at' => $member->inactive_paused_at]);
        }
        $account->forceFill(['status' => AccountStatus::Active, 'inactive_warned_at' => null, 'inactive_paused_at' => null,
            'inactivity_grace_until' => now()->addDays(7)])->save();
        $member->forceFill(['disabled_at' => null, 'inactive_paused_at' => null, 'inactive_warned_at' => null,
            'inactivity_grace_until' => now()->addDays(7)])->save();
        app(FamilyUsers::class)->follow($member, 'enable', $account->media_server_id);
        app(DiscordSync::class)->sync($member);
    }

    /**
     * Changes which libraries a member has on a server. A paused user only
     * gets the new choice stored; it is used when they are let back in.
     *
     * @param  array<int, string>|null  $libraryIds  null = all
     */
    public function changeLibraries(ServerAccount $account, ?array $libraryIds): void
    {
        AccessCoordinator::legacy($account->user_id);
        $driver = $account->mediaServer->driver();
        if ($account->status === AccountStatus::Active && $account->remote_id !== null) {
            if (! $driver instanceof ChangesLibraries) {
                throw new MediaServerException(__('Change the libraries on :server itself.', ['server' => $account->mediaServer->name]));
            }
            $driver->setLibraries($account->remote_id, $libraryIds);
        }
        $account->update(['library_ids' => $libraryIds, 'library_access_known' => true]);
        Audit::log('account.libraries_changed', $account, ['server' => $account->mediaServer->name, 'libraries' => $libraryIds === null ? 'all' : count($libraryIds)]);
    }

    /** Removes one of the member's users from its server (and the record). Throws when the server refuses. */
    public function removeOne(ServerAccount $account): void
    {
        AccessCoordinator::legacy($account->user_id);
        if ($account->remote_id !== null) {
            $account->mediaServer->driver()->delete($account->remote_id, (string) $account->remote_username);
        }
        Audit::log('account.removed', $account->user, ['server' => $account->mediaServer->name, 'remote_username' => $account->remote_username]);
        $account->delete();
    }

    /** Removes the member's users from the servers (and the records). Returns the servers that failed. */
    public function removeAll(User $user): array
    {
        AccessCoordinator::legacy($user->id);
        $failed = [];
        foreach ($user->serverAccounts()->with('mediaServer')->get() as $account) {
            try {
                if ($account->remote_id !== null) {
                    $account->mediaServer->driver()->delete($account->remote_id, (string) $account->remote_username);
                }
                Audit::log('account.removed', $user, ['server' => $account->mediaServer->name, 'remote_username' => $account->remote_username]);
                $account->delete();
            } catch (Throwable $e) {
                $failed[] = $account->mediaServer->name.': '.$e->getMessage();
            }
        }

        // Their family's extra users go along.
        array_push($failed, ...app(FamilyUsers::class)->follow($user, 'remove'));

        return $failed;
    }

    public function refreshMemberPending(User $member): void
    {
        if ($member->disabled_at === null && ! $member->hasAccessExpired() && Cache::add('clubarr:pending-check:'.$member->id, 1, 60)) {
            foreach ($member->serverAccounts()->with('mediaServer')->where('status', AccountStatus::Pending)->get() as $account) {
                $this->refreshPending($account);
            }
        }
    }

    /** Pending Silo links and Plex shares that the member has taken in the meantime. */
    public function refreshPending(ServerAccount $account, bool $throwOnFailure = false): void
    {
        if ($account->status !== AccountStatus::Pending || ! $account->mediaServer->is_enabled) {
            return;
        }
        try {
            $locked = Cache::lock('clubarr:pending-account:'.$account->id, 120)->get(function () use ($account) {
                $account->refresh();
                if ($account->status === AccountStatus::Pending && $account->mediaServer->is_enabled) {
                    $this->checkPending($account);
                }

                return true;
            });
            if ($locked !== true && $throwOnFailure) {
                throw new MediaServerException(__('This server account is already being checked. Try again shortly.'));
            }
        } catch (Throwable $error) {
            if ($throwOnFailure) {
                throw $error;
            }
            Log::info('Clubarr: pending account '.$account->id.' not checked: '.$error->getMessage());
        }
    }

    private function checkPending(ServerAccount $account): void
    {
        $driver = $account->mediaServer->driver();
        if (! ($driver instanceof UsesClaimLinks && $account->claim_id !== null) && ! $driver instanceof SharesWithPlexAccounts) {
            return;
        }
        Cache::put('clubarr:access-check:'.$account->id, now()->timestamp, now()->addDays(30));
        if ($driver instanceof UsesClaimLinks && $account->claim_id !== null) {
            $remote = $driver->claimedUser($account->claim_id);
            if ($remote !== null) {
                $this->finishPending($account, $remote);
                Audit::log('account.claimed', $account, ['server' => $account->mediaServer->name], $account->user_id);
            }
        } elseif ($driver instanceof SharesWithPlexAccounts) {
            // Known by ID after "Sign in with Plex"; by the email or name the member typed otherwise.
            $typed = mb_strtolower((string) $account->remote_username);
            $remote = collect($driver->users())->first(fn ($u) => $account->remote_id !== null
                ? $u->id === $account->remote_id
                : $typed !== '' && in_array($typed, [mb_strtolower($u->username), mb_strtolower((string) $u->email)], true));
            if ($remote !== null && $remote->id !== '') {
                $this->finishPending($account, $remote);
            }
        }
    }

    /** Replace a missing or expired Silo link without replacing a usable or already accepted one. */
    public function replaceUnavailableClaim(ServerAccount $account): bool
    {
        $result = Cache::lock('clubarr:pending-account:'.$account->id, 120)->get(function () use ($account) {
            $account->refresh()->load(['user', 'mediaServer']);
            $driver = $account->mediaServer->driver();
            if ($account->status !== AccountStatus::Pending || ! $account->mediaServer->is_enabled
                || $account->user->disabled_at !== null || $account->user->hasAccessExpired() || ! $driver instanceof SiloDriver) {
                throw new MediaServerException(__('This server account is not eligible for a new setup link.'));
            }
            if ($account->claim_id !== null) {
                $state = $driver->claimState($account->claim_id);
                if ($state === 'accepted') {
                    $this->checkPending($account);

                    return 'accepted';
                }
                if (! in_array($state, ['expired', 'missing'], true)) {
                    throw new MediaServerException(__('The member still has a usable Silo link. Send a setup reminder instead.'));
                }
            }
            $claim = $driver->createClaim($account->library_ids);
            $account->update(['claim_url' => $claim->url, 'claim_id' => $claim->id]);
            Audit::log('account.new_claim', $account, ['server' => $account->mediaServer->name]);

            return 'replaced';
        });
        if ($result === false) {
            throw new MediaServerException(__('This server account is already being checked. Try again shortly.'));
        }

        return $result === 'replaced';
    }

    private function finishPending(ServerAccount $account, RemoteUser $remote): void
    {
        $member = $account->user()->firstOrFail();
        $paused = $member->disabled_at !== null || $member->hasAccessExpired();
        if ($paused && ! $remote->isDisabled) {
            $account->mediaServer->driver()->disable($remote->id, $remote->username);
        }
        $account->update(['remote_id' => $remote->id, 'remote_username' => $remote->username,
            'status' => $paused || $remote->isDisabled ? AccountStatus::Disabled : AccountStatus::Active, 'claim_url' => null]);
    }
}
