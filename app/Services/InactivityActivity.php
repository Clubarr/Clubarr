<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Integrations\Tracearr;
use App\MediaServers\Contracts\ReadsWatchHistory;
use App\MediaServers\Data\RemoteUser;
use App\MediaServers\Drivers\MediaBrowserDriver;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Support\Collection;
use Throwable;

/** Fresh activity from the linked media accounts. Null means coverage could not be verified. */
final class InactivityActivity
{
    /** @var array<int, Collection<string, RemoteUser>|null> */
    private array $users = [];

    /** @var array<int, list<string>> */
    private array $playing = [];

    /** @var array<string, array<string, int>>|null */
    private ?array $plex = null;

    private ?int $plexSince = null;

    public function latest(User $member, int $since, ?int $serverId = null, string $signal = 'any'): ?int
    {
        $accounts = $member->serverAccounts->where('status', AccountStatus::Active)
            ->concat($member->extraUsers->where('status', AccountStatus::Active));
        $latest = 0;
        foreach ($accounts as $account) {
            $server = $account->mediaServer;
            if ($serverId !== null && $server->id !== $serverId) {
                continue;
            }
            if ($server->last_error !== null || ! $server->is_enabled || $account->remote_id === null) {
                return null;
            }
            if (! array_key_exists($server->id, $this->users)) {
                $this->users[$server->id] = $this->serverUsers($server);
            }
            $remote = $this->users[$server->id]?->get($account->remote_id);
            if ($remote === null || $remote->isDisabled || $remote->isAdmin) {
                return null;
            }
            $seen = $signal === 'portal' ? 0 : match ($server->type) {
                ServerType::Plex => $this->plexActivity($server, $remote->username, $since),
                ServerType::Silo => $this->watchActivity($server, $remote->id),
                default => $signal === 'playback' ? $this->watchActivity($server, $remote->id) : ($remote->lastSeen ?? 0),
            };
            if ($seen === null) {
                return null;
            }
            $latest = max($latest, $seen);
        }

        return $latest;
    }

    /** @return Collection<string, RemoteUser>|null */
    private function serverUsers(MediaServer $server): ?Collection
    {
        try {
            return collect($server->driver()->users())->keyBy('id');
        } catch (Throwable) {
            return null;
        }
    }

    private function watchActivity(MediaServer $server, string $remoteId): ?int
    {
        try {
            $driver = $server->driver();
            if ($driver instanceof MediaBrowserDriver
                && in_array($remoteId, $this->playing[$server->id] ??= $driver->playingUsers(), true)) {
                return now()->timestamp;
            }
            if ($driver instanceof ReadsWatchHistory) {
                $play = $driver->watched($remoteId, 1)[0] ?? [];

                return strtotime((string) ($play['started_at'] ?? '')) ?: 0;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function plexActivity(MediaServer $server, string $username, int $since): ?int
    {
        if ($this->plexSince === null || $since < $this->plexSince) {
            $this->plex = $this->plexHistory($since);
            $this->plexSince = $since;
        }
        $history = $this->plex[mb_strtolower($server->name)] ?? null;

        return $history === null || $username === '' ? null : ($history[mb_strtolower($username)] ?? 0);
    }

    /** @return array<string, array<string, int>> */
    private function plexHistory(int $since): array
    {
        $tracearr = Tracearr::fromSettings();
        if ($tracearr === null) {
            return [];
        }
        try {
            $servers = collect($tracearr->servers())->filter(fn (array $row) => ($row['server_type'] ?? '') === 'plex')
                ->groupBy(fn (array $row) => mb_strtolower((string) ($row['server_name'] ?? '')));
            $plays = $tracearr->history($since, 6000);
            if (count($plays) >= 6000) {
                return []; // The requested window could be truncated.
            }
            $history = [];
            $idToName = [];
            foreach ($servers as $name => $matches) {
                $row = $matches->first();
                if ($matches->count() !== 1 || ! empty($row['historical'])
                    || ! in_array(strtolower((string) ($row['status'] ?? '')), ['up', 'online', 'healthy', 'connected'], true)
                    || empty($row['server_id'])) {
                    continue;
                }
                $idToName[(string) $row['server_id']] = (string) $name;
                $history[(string) $name] = [];
            }
            foreach ([$plays, $tracearr->streams()] as $source => $rows) {
                foreach ($rows as $row) {
                    $name = $idToName[(string) ($row['server_id'] ?? '')] ?? null;
                    $username = mb_strtolower((string) ($row['username'] ?? $row['user']['username'] ?? ''));
                    if ($name !== null && $username !== '') {
                        $at = $source === 1 ? now()->getTimestamp() : (strtotime((string) ($row['stopped_at'] ?? $row['started_at'] ?? '')) ?: 0);
                        $history[$name][$username] = max($history[$name][$username] ?? 0, $at);
                    }
                }
            }

            return $history;
        } catch (Throwable) {
            return [];
        }
    }
}
