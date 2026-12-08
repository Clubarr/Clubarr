<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Contracts\ChangesLibraries;
use App\MediaServers\Drivers\MediaBrowserDriver;
use App\MediaServers\Drivers\SiloDriver;
use App\MediaServers\MediaServerException;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\MemberNote;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class MemberServerSupport
{
    public function __construct(private AccessManager $access) {}

    public function summary(User $member, ServerAccount $account): array
    {
        $server = $account->mediaServer;
        $check = Cache::get($this->cacheKey($account));
        $state = $this->accessState($member, $account, $check['state'] ?? null);
        $pending = $account->status === AccountStatus::Pending;
        $libraryDifference = $this->libraryDifference($account, $check ?? []);
        $accessDifference = $this->accessDifference($account, $check['state'] ?? null, $member);
        $canComplete = $pending && in_array($server->type, [ServerType::Silo, ServerType::Plex], true) && $server->is_enabled && $member->disabled_at === null && ! $member->hasAccessExpired();
        $parameters = [$member, $account];
        $libraryEditMode = match (true) {
            ! $server->is_enabled, $account->remote_id === null => 'unavailable',
            $account->status !== AccountStatus::Active => 'saved',
            $server->type->can(ChangesLibraries::class) => 'remote',
            default => 'unavailable',
        };
        $catalogueIds = $server->libraries->pluck('external_id')->all();

        return [
            'id' => $account->id, 'name' => $server->name, 'type' => $server->type->label(), 'user' => $account->remote_username,
            'state' => $state, 'status' => self::message($state),
            'savedAccess' => $pending ? __('Setup pending') : ($this->shouldEnable($account, $member) ? __('Enabled') : __('Disabled')),
            'lastCheck' => isset($check['at']) ? Carbon::createFromTimestamp($check['at'])->diffForHumans() : null,
            'remoteState' => isset($check['state']) ? self::message($check['state']) : null,
            'remoteLibraries' => isset($check['all']) ? $this->libraryNames($account, $check['all'] ? null : $check['libraries']) : null,
            'savedLibraries' => ! $account->knowsLibraryAccess()
                ? null : $this->libraryNames($account, $account->library_ids),
            'libraryScope' => ! $account->knowsLibraryAccess() ? 'unknown' : ($account->library_ids === null ? 'all' : 'restricted'),
            'catalogueCount' => count($catalogueIds),
            'missingLibraryCount' => count(array_diff($account->library_ids ?? [], $catalogueIds)),
            'libraryEditMode' => $libraryEditMode,
            'libraryRevision' => $this->libraryRevision($member, $account),
            'libraryDifference' => $libraryDifference,
            'accessDifference' => $accessDifference,
            'applyLibrariesUrl' => $server->is_enabled && $libraryDifference && $this->shouldEnable($account, $member)
                && ($check['state'] ?? null) === 'confirmed' && $server->type->can(ChangesLibraries::class)
                ? route('filament.admin.studio.members.server-action', [...$parameters, 'apply-libraries']) : null,
            'copyLibrariesUrl' => $server->is_enabled && isset($check['all']) && ($libraryDifference || ! $account->knowsLibraryAccess())
                ? route('filament.admin.studio.members.server-action', [...$parameters, 'copy-libraries']) : null,
            'syncAccessUrl' => $server->is_enabled && $accessDifference
                ? route('filament.admin.studio.members.server-action', [...$parameters, 'sync-access']) : null,
            'checkUrl' => $server->is_enabled && ($account->remote_id !== null
                || ($pending && ($server->type === ServerType::Plex || $account->claim_id !== null)))
                ? route('filament.admin.studio.members.server-action', [...$parameters, 'check']) : null,
            'remindUrl' => $canComplete && in_array($state, ['plex_waiting', 'silo_waiting', 'check_failed'], true)
                && app(SiteSettings::class)->get('mail_enabled') === '1'
                ? route('filament.admin.studio.members.server-action', [...$parameters, 'remind']) : null,
            'replaceUrl' => $canComplete && $server->type === ServerType::Silo
                && in_array($state, ['silo_link_missing', 'silo_link_expired'], true)
                ? route('filament.admin.studio.members.server-action', [...$parameters, 'replace-link']) : null,
            'inviteUrl' => $account->invitation_id === null ? null : route('filament.admin.studio.invitations.detail', $account->invitation_id).'#invitation-progress',
            'saveUrl' => $libraryEditMode !== 'unavailable'
                ? route('filament.admin.studio.members.libraries', $parameters) : null,
            'removeUrl' => route('filament.admin.studio.members.unlink', $parameters),
            'all' => $account->library_ids === null, 'selected' => $account->library_ids ?? [],
            'selectionUnknown' => ! $account->knowsLibraryAccess(),
            'libraries' => $server->libraries->map->only(['name', 'external_id']),
        ];
    }

    /** Detect stale edit drafts without exposing remote account identifiers or credentials. */
    public function libraryRevision(User $member, ServerAccount $account): string
    {
        $server = $account->mediaServer;
        $catalogue = $server->libraries->pluck('external_id')->sort()->values()->all();

        return hash('sha256', json_encode([
            $this->cacheKey($account), $server->id, $server->type, $server->is_enabled, $catalogue,
            $member->disabled_at, $member->access_expires_at,
        ]));
    }

    private function shouldEnable(ServerAccount $account, ?User $member = null): bool
    {
        $member ??= $account->user;

        return $account->status === AccountStatus::Active && $member->disabled_at === null && ! $member->hasAccessExpired();
    }

    private function accessDifference(ServerAccount $account, ?string $state, ?User $member = null): bool
    {
        return $account->status !== AccountStatus::Pending
            && in_array($state, ['confirmed', 'remote_disabled'], true)
            && ($state === 'confirmed') !== $this->shouldEnable($account, $member);
    }

    private function libraryDifference(ServerAccount $account, array $check): bool
    {
        return isset($check['all']) && $account->knowsLibraryAccess()
            && ($check['all'] !== ($account->library_ids === null) || ($account->library_ids !== null
                && (array_diff($check['libraries'], $account->library_ids) !== [] || array_diff($account->library_ids, $check['libraries']) !== [])));
    }

    public function reconcile(ServerAccount $account, string $action): string
    {
        $result = Cache::lock('clubarr:account-reconcile:'.$account->id, 120)->get(function () use ($account, $action): string {
            $account->refresh()->load(['user', 'mediaServer']);
            if ($account->status === AccountStatus::Pending || $account->remote_id === null || ! $account->mediaServer->is_enabled) {
                throw new MediaServerException(__('Check this linked account before reconciling its access.'));
            }
            $checked = Cache::get($this->cacheKey($account));
            $snapshot = $this->observe($account);
            if ($checked === null || array_diff_key($checked, ['at' => true]) !== $snapshot) {
                $this->saveObservation($account, $snapshot);

                return __('The server access changed. Review the current result before making a change.');
            }

            $driver = $account->mediaServer->driver();
            if ($action === 'copy-libraries' && isset($snapshot['all'])) {
                $account->update(['library_ids' => $snapshot['all'] ? null : $snapshot['libraries'], 'library_access_known' => true]);
            } elseif ($action === 'apply-libraries' && $this->shouldEnable($account) && $snapshot['state'] === 'confirmed'
                && $this->libraryDifference($account, $snapshot) && $driver instanceof ChangesLibraries) {
                $driver->setLibraries($account->remote_id, $account->library_ids);
            } elseif ($action === 'sync-access' && $this->accessDifference($account, $snapshot['state'])) {
                $username = (string) $account->remote_username;
                if ($this->shouldEnable($account)) {
                    $driver->enable($account->remote_id, $username, $account->library_ids);
                } else {
                    $driver->disable($account->remote_id, $username);
                }
            } else {
                throw new MediaServerException(__('This change is no longer available. Review the account first.'));
            }
            Audit::log('account.access_reconciled', $account, ['action' => $action, 'server' => $account->mediaServer->name]);

            return __('Access updated. :status', ['status' => $this->check($account)]);
        });
        if ($result === false) {
            throw new MediaServerException(__('This account is already being updated. Try again shortly.'));
        }

        return $result;
    }

    private function accessState(User $member, ServerAccount $account, ?string $checked): string
    {
        return match (true) {
            $member->disabled_at !== null => 'membership_paused',
            $member->hasAccessExpired() => 'membership_expired',
            ! $account->mediaServer->is_enabled => 'server_disabled',
            $account->inactive_paused_at !== null && $account->status === AccountStatus::Disabled => 'inactivity_paused',
            $account->status === AccountStatus::Disabled => 'remote_disabled',
            $account->mediaServer->last_error !== null && $checked === null => 'check_failed',
            $checked !== null => $checked,
            $account->status === AccountStatus::Active => $account->remote_id === null ? 'unlinked' : 'active',
            $account->mediaServer->type === ServerType::Plex => 'plex_waiting',
            $account->mediaServer->type === ServerType::Silo => $account->claim_id === null ? 'silo_link_missing' : 'silo_waiting',
            default => 'unlinked',
        };
    }

    public static function message(string $state): string
    {
        return match ($state) {
            'active' => __('Active in Clubarr'),
            'confirmed' => __('Access confirmed on the server'),
            'membership_paused' => __('Clubarr membership paused'),
            'membership_expired' => __('Clubarr membership expired'),
            'server_disabled' => __('Media server disabled'),
            'inactivity_paused' => __('Access paused for inactivity'),
            'remote_disabled' => __('Server access disabled'),
            'check_failed' => __('Could not verify access with the server'),
            'plex_waiting' => __('Plex share acceptance is unconfirmed'),
            'silo_waiting' => __('Waiting for the member to finish Silo setup'),
            'silo_link_missing' => __('Silo setup link is missing'),
            'silo_link_expired' => __('Silo setup link has expired or been withdrawn'),
            'silo_claim_unconfirmed' => __('Silo accepted the link, but the account could not be confirmed'),
            'remote_missing' => __('Account or share not found on the server'),
            default => __('No server account could be linked yet'),
        };
    }

    /** @param list<string>|null $ids */
    private function libraryNames(ServerAccount $account, ?array $ids): string
    {
        if ($ids === null) {
            return __('All libraries');
        }
        $names = $account->mediaServer->libraries->pluck('name', 'external_id');

        return $ids === [] ? __('No libraries') : implode(', ', array_map(
            fn (string $id) => $names->get($id) ?? __('Unknown library (:id)', ['id' => $id]), $ids,
        ));
    }

    public function check(ServerAccount $account): string
    {
        try {
            $pending = $account->status === AccountStatus::Pending;
            if ($pending) {
                $this->access->refreshPending($account, throwOnFailure: true);
            }
            $snapshot = $pending && $account->status === AccountStatus::Active
                ? ['state' => 'confirmed'] : $this->observe($account);
        } catch (Throwable $error) {
            report($error);
            $snapshot = ['state' => 'check_failed'];
        }
        $this->saveObservation($account, $snapshot);
        Audit::log('account.access_checked', $account->user, ['server' => $account->mediaServer->name, 'state' => $snapshot['state']]);

        return self::message($snapshot['state']);
    }

    private function saveObservation(ServerAccount $account, array $snapshot): void
    {
        Cache::put($this->cacheKey($account), $snapshot + ['at' => now()->timestamp], now()->addDays(7));
    }

    /** @return array{state: string, all?: ?bool, libraries?: list<string>} */
    private function observe(ServerAccount $account): array
    {
        $driver = $account->mediaServer->driver();
        if ($account->status === AccountStatus::Pending) {
            if ($driver instanceof SiloDriver) {
                $state = $account->claim_id === null ? 'missing' : $driver->claimState($account->claim_id);

                return ['state' => match ($state) {
                    'accepted' => 'silo_claim_unconfirmed',
                    'expired' => 'silo_link_expired',
                    'missing' => 'silo_link_missing',
                    default => 'silo_waiting',
                }];
            }

            return ['state' => $account->mediaServer->type === ServerType::Plex ? 'plex_waiting' : 'unlinked'];
        }
        if ($account->remote_id === null) {
            return ['state' => 'unlinked'];
        }
        if ($driver instanceof MediaBrowserDriver) {
            $remote = $driver->observedAccess($account->remote_id);

            return $remote === null ? ['state' => 'remote_missing'] : [
                'state' => $remote['enabled'] ? 'confirmed' : 'remote_disabled', 'all' => $remote['all'], 'libraries' => $remote['libraries'],
            ];
        }
        if ($driver instanceof SiloDriver) {
            $remote = $driver->observedUser($account->remote_id);

            return ['state' => $remote === null ? 'remote_missing' : ($remote->isDisabled ? 'remote_disabled' : 'confirmed')];
        }
        foreach ($driver->users() as $user) {
            if ($user->id === $account->remote_id) {
                return ['state' => $user->isDisabled ? 'remote_disabled' : 'confirmed'];
            }
        }

        return ['state' => $account->status === AccountStatus::Disabled && $account->mediaServer->type === ServerType::Plex ? 'remote_disabled' : 'remote_missing'];
    }

    public function remind(ServerAccount $account): string
    {
        $member = $account->user;
        $state = $this->accessState($member, $account, Cache::get($this->cacheKey($account))['state'] ?? null);
        if ($account->status !== AccountStatus::Pending || ! in_array($state, ['plex_waiting', 'silo_waiting', 'check_failed'], true)
            || ! in_array($account->mediaServer->type, [ServerType::Silo, ServerType::Plex], true)
            || ($account->mediaServer->type === ServerType::Silo && $account->claim_id === null)
            || app(SiteSettings::class)->get('mail_enabled') !== '1') {
            throw new MediaServerException(__('A setup reminder is unavailable for this account.'));
        }
        $key = 'clubarr:server-setup-reminder:'.$account->id;
        if (! Cache::add($key, true, now()->addHours(24))) {
            throw new MediaServerException(__('A setup reminder has already been sent for this server in the last 24 hours.'));
        }
        try {
            app(SiteMail::class)->apply();
            $name = $account->mediaServer->name;
            $step = $account->mediaServer->type === ServerType::Plex
                ? __('Accept the library share in Plex using the account you used to join.')
                : __('Use the setup link on your My access page to finish creating your server account.');
            $member->notify(new MemberNote(__('Finish setting up :server', ['server' => $name]),
                __('Your access to :server still needs a setup step.', ['server' => $name])."\n\n".$step."\n\n".route('filament.app.studio.access').'#server-'.$account->id));
            Audit::log('account.setup_reminded', $member, ['server' => $name]);

            return __('Setup reminder emailed for :server.', ['server' => $name]);
        } catch (Throwable $error) {
            Cache::forget($key);
            report($error);

            throw new MediaServerException(__('The reminder could not be emailed. Check the email settings.'));
        }
    }

    public function replaceLink(ServerAccount $account): string
    {
        return $this->access->replaceUnavailableClaim($account)
            ? __('New Silo setup link ready. The member can open it in My access.')
            : $this->check($account);
    }

    private function cacheKey(ServerAccount $account): string
    {
        $revision = hash('sha256', json_encode([$account->status, $account->remote_id, $account->claim_id, $account->library_ids, $account->knowsLibraryAccess(), $account->updated_at]));

        return 'clubarr:member-server-check:'.$account->id.':'.$revision;
    }
}
