<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Data\ServerInfo;
use App\MediaServers\MediaServerException;
use App\Models\ExtraUser;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Access\AccessCoordinator;
use App\Services\Health\Heartbeats;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Checks a media server and reads its libraries into Clubarr. */
class ServerSync
{
    private const LOCK_SECONDS = 900;

    private const REMOVAL_CONFIRM_SECONDS = 60;

    /** @return array{libraries: array<string, mixed>|null, users: array<string, mixed>|null} */
    public static function diagnostics(MediaServer $server): array
    {
        return [
            'libraries' => self::observation($server, 'libraries'),
            'users' => self::observation($server, 'users'),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function observation(MediaServer $server, string $kind): ?array
    {
        try {
            $row = Cache::get('clubarr:sync-status:'.$server->id.':'.$kind);

            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function status(MediaServer $server, string $kind, string $state, int $affected = 0): void
    {
        try {
            Cache::put('clubarr:sync-status:'.$server->id.':'.$kind, [
                'state' => $state, 'at' => now()->toIso8601String(), 'affected' => $affected,
            ], now()->addDays(7));
        } catch (Throwable) {
            // Diagnostics must not turn a completed sync into a failure.
        }
    }

    private static function lockKey(MediaServer $server): string
    {
        return 'clubarr:server-sync:'.$server->id;
    }

    /** Refuse applying a response read using an obsolete connection. */
    private function assertCurrent(MediaServer $server): void
    {
        $current = $server->fresh();
        if ($current === null || $current->type !== $server->type || $current->url !== $server->url
            || $current->api_key !== $server->api_key || $current->is_enabled !== $server->is_enabled) {
            throw new MediaServerException('The server connection changed during synchronization. Try again.');
        }
    }

    private function libraryCandidateKey(MediaServer $server): string
    {
        // Scope confirmation to the saved connection, without storing its key.
        return 'clubarr:library-removal:'.$server->id.':'.hash('sha256', $server->url.'|'.$server->getRawOriginal('api_key'));
    }

    /** Throws MediaServerException with a reason the admin can act on. */
    public function check(MediaServer $server): ServerInfo
    {
        try {
            $info = $server->driver()->test();
        } catch (MediaServerException $e) {
            $this->note($server, $e->getMessage());

            throw $e;
        } catch (Throwable $e) {
            report($e);
            $this->note($server, __('Unexpected error: :class', ['class' => class_basename($e)]));

            throw new MediaServerException(__('Unexpected error while checking :name. See the log.', ['name' => $server->name]));
        }
        $this->note($server, null);
        if ($server->exists && $info->version !== null) {
            MediaServer::whereKey($server->id)->update(['settings' => json_encode(array_merge($server->fresh()->settings ?? [], ['version' => $info->version]))]);
        }

        return $info;
    }

    /** Read a complete catalogue before applying it atomically. */
    public function syncLibraries(MediaServer $server): int
    {
        $result = Cache::lock(self::lockKey($server), self::LOCK_SECONDS)->get(function () use ($server): int {
            self::status($server, 'libraries', 'running');
            try {
                return $this->readLibraries($server);
            } catch (Throwable $error) {
                if ((self::observation($server, 'libraries')['state'] ?? null) !== 'held') {
                    self::status($server, 'libraries', 'failed');
                }
                throw $error;
            }
        });
        if ($result === false) {
            throw new MediaServerException('This server is already synchronizing. Try again shortly.');
        }

        return $result;
    }

    private function readLibraries(MediaServer $server): int
    {
        $this->assertCurrent($server);
        $libraries = $server->driver()->libraries();
        $seen = [];
        foreach ($libraries as $library) {
            if ($library->id === '' || in_array($library->id, $seen, true)) {
                throw new MediaServerException('The server returned an invalid library catalogue. The existing catalogue was kept.');
            }
            $seen[] = $library->id;
        }
        $this->assertCurrent($server);
        $existing = $server->libraries()->pluck('external_id')->all();
        $missing = array_values(array_diff($existing, $seen));
        $key = $this->libraryCandidateKey($server);
        if ($missing !== []) {
            // An empty answer is never sufficient evidence that all libraries were deleted.
            $candidate = Cache::get($key);
            sort($missing, SORT_STRING);
            $confirmed = $seen !== [] && is_array($candidate) && ($candidate['missing'] ?? null) === $missing
                && is_int($candidate['at'] ?? null) && $candidate['at'] <= now()->timestamp - self::REMOVAL_CONFIRM_SECONDS;
            if (! $confirmed) {
                if ($seen === []) {
                    Cache::forget($key);
                } elseif (! is_array($candidate) || ($candidate['missing'] ?? null) !== $missing) {
                    Cache::put($key, ['missing' => $missing, 'at' => now()->timestamp], now()->addDay());
                }
                self::status($server, 'libraries', 'held', count($missing));
                Audit::log('server.library_sync_held', $server, ['missing' => count($missing)]);

                throw new MediaServerException('Library removal held for safety. The existing catalogue was kept. Retry after the server is available.');
            }
        }
        DB::transaction(function () use ($server, $libraries, $seen): void {
            $this->assertCurrent($server);
            foreach ($libraries as $library) {
                Library::updateOrCreate(['media_server_id' => $server->id, 'external_id' => $library->id], ['name' => $library->name, 'kind' => $library->kind]);
            }
            $server->libraries()->whereNotIn('external_id', $seen)->delete();
        });
        Cache::forget($key);
        Heartbeats::mark('libraries:'.$server->id);
        self::status($server, 'libraries', 'ok');

        return count($seen);
    }

    /**
     * Brings Clubarr up to date with the server's users: disabled or active
     * as the server says; a user deleted on the server loses that access in
     * Clubarr (a member left with no servers is paused, not deleted); and
     * counts the server's users that no member has. When most users seem
     * gone at once, nothing is removed: that looks like a server problem.
     *
     * @return array{changed: int, missing: int, removed: int, unlinked: int, held: bool}
     */
    public function syncUsers(MediaServer $server): array
    {
        $result = Cache::lock(self::lockKey($server), self::LOCK_SECONDS)->get(function () use ($server): array {
            self::status($server, 'users', 'running');
            try {
                return $this->readUsers($server);
            } catch (Throwable $error) {
                self::status($server, 'users', 'failed');
                throw $error;
            }
        });
        if ($result === false) {
            throw new MediaServerException('This server is already synchronizing. Try again shortly.');
        }

        return $result;
    }

    /** @return array{changed: int, missing: int, removed: int, unlinked: int, held: bool} */
    private function readUsers(MediaServer $server): array
    {
        $this->assertCurrent($server);
        $rows = $server->driver()->users();
        $ids = array_map(fn ($user) => $user->id, $rows);
        if (in_array('', $ids, true) || count(array_unique($ids)) !== count($ids)) {
            throw new MediaServerException('The server returned an invalid user list. No linked accounts were changed.');
        }
        $this->assertCurrent($server);
        $remote = collect($rows)->keyBy('id');
        $changed = 0;
        $gone = [];
        $accounts = $server->accounts()->with('user')->whereNotNull('remote_id')->where('status', '!=', AccountStatus::Pending)->get();
        foreach ($accounts as $account) {
            if (AccessCoordinator::managed($account->user_id)) {
                continue;
            }
            $user = $remote->get((string) $account->remote_id);
            if ($user === null) {
                // Plex disables access by removing the share. Keep the link so it can be restored.
                if ($server->type !== ServerType::Plex || $account->status !== AccountStatus::Disabled
                    || ($account->inactive_paused_at === null && $account->user->disabled_at === null && ! $account->user->hasAccessExpired())) {
                    $gone[] = $account;
                }

                continue;
            }
            if ($user->lastSeen !== null) {
                self::seen($account->user, $user->lastSeen);
            }
            $status = $user->isDisabled ? AccountStatus::Disabled : AccountStatus::Active;
            if ($account->status !== $status || $account->remote_username !== $user->username) {
                $account->update(['status' => $status, 'remote_username' => $user->username]);
                $changed++;
            }
        }
        $pendingFailures = 0;
        foreach ($server->accounts()->with('mediaServer')->where('status', AccountStatus::Pending)->get() as $account) {
            try {
                app(AccessManager::class)->refreshPending($account, throwOnFailure: true);
            } catch (Throwable) {
                $pendingFailures++;
            }
        }

        $held = $gone !== [] && (count($gone) > max(3, intdiv($accounts->count(), 2)) || $remote->isEmpty());
        $removed = 0;
        if ($held) {
            Audit::log('server.sync_held', $server, ['missing' => count($gone)]);
        } else {
            foreach ($gone as $account) {
                // A concurrent link/access change may have replaced this account.
                $current = $server->accounts()->with('user')->find($account->id);
                if ($current !== null && $current->remote_id === $account->remote_id && $current->status === $account->status
                    && $current->updated_at?->equalTo($account->updated_at)) {
                    $this->forgetGone($current, $server);
                    $removed++;
                }
            }
        }

        $linked = $server->accounts()->whereNotNull('remote_id')->pluck('remote_id')
            ->concat(ExtraUser::where('media_server_id', $server->id)->pluck('remote_id'))->map(fn ($id) => (string) $id)->all();
        $unlinked = UnmanagedUsers::observe($server, $remote->reject(fn ($u) => $u->isAdmin || $u->id === '' || in_array($u->id, $linked, true))->values()->all());

        Cache::forget('clubarr:remote-users:'.$server->id);
        if ($pendingFailures > 0) {
            Audit::log('server.pending_sync_incomplete', $server, ['count' => $pendingFailures]);
            self::status($server, 'users', 'partial', $pendingFailures);
        } elseif ($held) {
            self::status($server, 'users', 'held', count($gone));
        } else {
            Heartbeats::mark('sync:'.$server->id);
            self::status($server, 'users', 'ok');
        }

        return ['changed' => $changed, 'missing' => count($gone), 'removed' => $removed, 'unlinked' => $unlinked, 'held' => $held];
    }

    /** Notes that a member watched or used a media account. */
    public static function seen(User $member, int $at): void
    {
        if ($at > now()->getTimestamp() + 3600 || ($member->last_seen_at !== null && $member->last_seen_at->getTimestamp() >= $at)) {
            return;
        }
        $member->forceFill(['last_seen_at' => Carbon::createFromTimestamp($at)])->saveQuietly();
    }

    /** A user deleted on the server: the access goes in Clubarr; a member left with none is paused. */
    private function forgetGone(ServerAccount $account, MediaServer $server): void
    {
        $member = $account->user;
        $account->delete();
        Audit::log('account.gone_on_server', $member, ['server' => $server->name, 'remote_username' => $account->remote_username], null);
        if (! $member->is_admin && $member->disabled_at === null && ! $member->serverAccounts()->exists()) {
            $member->forceFill(['disabled_at' => now()])->save();
            Audit::log('member.disabled', $member, ['reason' => 'no servers left'], null);
            app(DiscordSync::class)->sync($member);
        }
    }

    private function note(MediaServer $server, ?string $error): void
    {
        if (! $server->exists) {
            return;
        }
        $was = MediaServer::whereKey($server->id)->value('last_error');
        // A query, not save(): $server may hold unsaved changes (a new key being tried).
        MediaServer::whereKey($server->id)->update(['last_checked_at' => now(), 'last_error' => $error === null ? null : mb_substr($error, 0, 500)]);
        if (($was === null) !== ($error === null)) {
            Audit::log($error === null ? 'server.up' : 'server.down', $server, $error === null ? [] : ['error' => mb_substr($error, 0, 200)]);
        }
    }
}
