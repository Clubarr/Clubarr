<?php

namespace App\Analytics;

use App\Enums\ServerType;
use App\Integrations\Tautulli;
use App\Integrations\Tracearr;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Contracts\ReadsWatchHistory;
use App\MediaServers\Drivers\SiloDriver;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\ServerAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * History Clubarr did not see live: Tracearr's or Tautulli's plays (Plex,
 * Jellyfin, Emby), and Silo's native playback history, read per member.
 * Silo can also report live sessions; exact observed IDs are excluded here. Every row is keyed on its source, so importing
 * again adds nothing twice.
 */
final class ActivityImport
{
    /** @return int rows added */
    public function fromWatchSource(int $days, bool $mappedOnly = false): int
    {
        if ($mappedOnly && ! MediaServer::query()->where('is_enabled', true)->where('monitoring_source', 'tracearr')->whereNotNull('tracearr_server_id')->exists()) {
            return 0;
        }
        $source = Tracearr::fromSettings() ?? ($mappedOnly ? null : Tautulli::fromSettings());
        if ($source === null) {
            return 0;
        }
        $name = $source instanceof Tracearr ? 'tracearr' : 'tautulli';
        $correlations = $source instanceof Tracearr ? new TracearrHistoryIdentity($source) : null;
        $tracearrRows = [];
        $servers = MediaServer::query()->get();
        $since = now()->subDays($days);
        // Plays Clubarr already saw live are not imported again: same server and user, started within ten minutes.
        $live = $mappedOnly ? collect() : PlaySession::query()->where('source', PlaySession::SOURCE_LIVE)->where('started_at', '>=', $since->copy()->subDay())->whereNotNull('remote_user')
            ->get(['media_server_id', 'remote_user', 'started_at'])->groupBy(fn (PlaySession $p) => $p->media_server_id.'|'.mb_strtolower((string) $p->remote_user))
            ->map(fn ($plays) => $plays->map(fn (PlaySession $p) => $p->started_at->getTimestamp())->all());
        $rows = [];
        foreach ($source->history($since->getTimestamp(), 20000) as $play) {
            $server = $this->serverFor($servers, $play, $source instanceof Tracearr);
            $started = strtotime((string) ($play['started_at'] ?? '')) ?: 0;
            $user = mb_strtolower((string) ($play['username'] ?? ''));
            if ($server === null || ! $server->is_enabled || $started === 0 || ($mappedOnly && $server->monitoring_source !== 'tracearr')) {
                continue;
            }
            if ($server->monitoring_source === 'tracearr') {
                $ended = strtotime((string) ($play['stopped_at'] ?? '')) ?: 0;
                if (! $source instanceof Tracearr || $server->monitoring_since === null || $started < $server->monitoring_since->getTimestamp()
                    || $ended < $started || $ended > now()->getTimestamp() || ! is_string($play['id'] ?? null) || $play['id'] === '') {
                    continue;
                }
                $account = $correlations?->account($server, $play, $started);
                $row = $this->row($server, 'tracearr', $play, $started, $account->remote_username ?? '', $account?->user_id);
                $row['session_key'] = 'tr:'.hash('sha256', $play['id']);
                $row['last_seen_at'] = $row['ended_at'] = Carbon::createFromTimestamp($ended);
                $tracearrRows[$server->id][$row['session_key']] ??= $row;

                continue;
            }
            // Native Silo history is authoritative; explicitly configured native
            // monitoring never imports another provider's historical plays.
            if ($server->type === ServerType::Silo || $server->monitoring_source === 'native' || $server->tracearr_server_id !== null || $server->monitoring_since !== null) {
                continue;
            }
            $seen = $live[$server->id.'|'.$user] ?? [];
            if (array_filter($seen, fn (int $at) => abs($at - $started) <= 600) !== []) {
                continue;
            }
            $rows[] = $this->row($server, $name, $play, $started, (string) ($play['username'] ?? ''), $this->userIds($server)[$user] ?? null);
        }

        // Tracearr's play ID is stable even if a resume chain's start is
        // revised. Keep existing rows (including unassigned ones) intact.
        foreach ($tracearrRows as $serverId => $byKey) {
            foreach (array_chunk($byKey, 500, true) as $chunk) {
                $existing = PlaySession::query()->where('media_server_id', $serverId)->where('source', 'tracearr')
                    ->whereIn('session_key', array_keys($chunk))->pluck('session_key')->all();
                $rows = [...$rows, ...array_values(array_diff_key($chunk, array_fill_keys($existing, true)))];
            }
        }

        return $this->insert($rows);
    }

    /** Native per-account history, including Silo during live API outages. @return int rows added */
    public function fromServerHistory(): int
    {
        $added = 0;
        foreach (MediaServer::query()->where('is_enabled', true)->get() as $server) {
            if ($server->monitoring_source === 'tracearr') {
                continue;
            }
            $driver = $server->driver();
            if (($driver instanceof ReadsSessions && ! $driver instanceof SiloDriver) || ! $driver instanceof ReadsWatchHistory) {
                continue;
            }
            $rows = [];
            $seenSessions = [];
            foreach (ServerAccount::query()->where('media_server_id', $server->id)->whereNotNull('remote_id')->get(['user_id', 'remote_id', 'remote_username']) as $account) {
                try {
                    $plays = $driver->watched((string) $account->remote_id, 300);
                } catch (Throwable) {
                    continue; // Next time; the server's own health shows the failure.
                }
                $keys = $driver instanceof SiloDriver ? array_values(array_filter(array_map(fn (array $play) => is_string($play['session_id'] ?? null) && $play['session_id'] !== '' ? SiloDriver::sessionKey($play['session_id']) : null, $plays))) : [];
                $live = $keys === [] ? [] : PlaySession::query()->where('media_server_id', $server->id)->whereIn('source', [PlaySession::SOURCE_LIVE, 'history'])->whereIn('session_key', $keys)->pluck('session_key')->all();
                foreach ($plays as $play) {
                    if (is_string($play['session_id'] ?? null) && in_array(SiloDriver::sessionKey($play['session_id']), $live, true)) {
                        if (($play['measured_duration'] ?? null) === true && is_int($play['duration_ms'] ?? null)) {
                            $matches = PlaySession::query()->where('media_server_id', $server->id)->where('source', PlaySession::SOURCE_LIVE)
                                ->where('session_key', SiloDriver::sessionKey($play['session_id']))->get();
                            $observed = $matches->count() === 1 ? $matches->first() : null;
                            if ($observed !== null && $observed->ended_at !== null && $observed->user_id === $account->user_id && $observed->watched_ms !== $play['duration_ms']) {
                                $observed->forceFill(['watched_ms' => $play['duration_ms']])->save();
                            }
                        }

                        continue;
                    }
                    $started = strtotime((string) ($play['started_at'] ?? '')) ?: 0;
                    if ($started > 0 && ($server->monitoring_since === null || $started >= $server->monitoring_since->getTimestamp())) {
                        $row = $this->row($server, 'history', $play, $started, (string) $account->remote_username, (int) $account->user_id);
                        if ($driver instanceof SiloDriver && is_string($play['session_id'] ?? null) && $play['session_id'] !== '') {
                            $legacy = PlaySession::query()->where('media_server_id', $server->id)->where('source', 'history')->where('session_key', $row['session_key'])->where('started_at', $row['started_at'])->exists();
                            $row['session_key'] = SiloDriver::sessionKey($play['session_id']);
                            if ($legacy || isset($seenSessions[$row['session_key']])) {
                                continue;
                            }
                            $seenSessions[$row['session_key']] = true;
                        }
                        $rows[] = $row;
                    }
                }
            }
            $added += $this->insert($rows);
        }

        return $added;
    }

    /** @var array<int, array<string, int>> server => lower user name => member */
    private array $userIds = [];

    /** @return array<string, int> */
    private function userIds(MediaServer $server): array
    {
        return $this->userIds[$server->id] ??= ServerAccount::query()->where('media_server_id', $server->id)->whereNotNull('remote_username')->get(['user_id', 'remote_username'])
            ->mapWithKeys(fn (ServerAccount $a) => [mb_strtolower((string) $a->remote_username) => (int) $a->user_id])->all();
    }

    /**
     * @param  Collection<int, MediaServer>  $servers
     * @param  array<string, mixed>  $play
     */
    private function serverFor($servers, array $play, bool $tracearr): ?MediaServer
    {
        $type = ServerType::tryFrom((string) ($play['server_type'] ?? ''));
        if ($type === null) {
            return null;
        }
        if ($tracearr && is_string($play['server_id'] ?? null) && $play['server_id'] !== '') {
            $mapped = $servers->where('tracearr_server_id', $play['server_id']);
            if ($mapped->isNotEmpty()) {
                return $mapped->count() === 1 && $mapped->first()->type === $type ? $mapped->first() : null;
            }
        }
        if ($tracearr && is_string($play['server_id'] ?? null) && $servers->contains(fn (MediaServer $s) => $s->type === $type && $s->tracearr_server_id !== null)) {
            return null; // A known mapping must not fall through to a same-type name guess.
        }
        $ofType = $servers->filter(fn (MediaServer $s) => $s->type === $type && $s->is_enabled && $s->tracearr_server_id === null && $s->monitoring_source === 'auto' && $s->monitoring_since === null);
        $byName = $ofType->filter(fn (MediaServer $s) => mb_strtolower($s->name) === mb_strtolower((string) ($play['server_name'] ?? '')));
        if ($byName->count() === 1) {
            return $byName->first();
        }
        if ($byName->count() > 1) {
            return null;
        }

        return $ofType->count() === 1 ? $ofType->first() : null;
    }

    /**
     * @param  array<string, mixed>  $play
     * @return array<string, mixed>
     */
    private function row(MediaServer $server, string $source, array $play, int $started, string $username, ?int $userId = null): array
    {
        $watched = (int) ($play['duration_ms'] ?? 0);
        $show = trim((string) ($play['show_title'] ?? '')) ?: null;
        $at = Carbon::createFromTimestamp($started);

        return [
            'media_server_id' => $server->id, 'user_id' => $userId, 'source' => $source,
            'session_key' => 'imp:'.sha1($source.'|'.$username.'|'.$started.'|'.($play['media_title'] ?? '').'|'.($play['item'] ?? '')),
            'remote_user' => $username === '' ? null : mb_substr($username, 0, 120), 'title' => mb_substr($show ?? ((string) ($play['media_title'] ?? '') ?: '?'), 0, 250),
            'show' => $show === null ? null : mb_substr($show, 0, 250), 'episode' => $show === null ? null : mb_substr((string) ($play['media_title'] ?? ''), 0, 250),
            'media_type' => mb_substr((string) ($play['media_type'] ?? ''), 0, 20) ?: null,
            'client' => mb_substr((string) ($play['player'] ?? ''), 0, 80) ?: null, 'device' => mb_substr((string) ($play['device'] ?? ''), 0, 120) ?: null,
            'platform' => mb_substr((string) ($play['platform'] ?? ''), 0, 80) ?: null,
            'watched_ms' => $watched > 0 ? $watched : null, 'started_at' => $at, 'last_seen_at' => $at->copy()->addMilliseconds($watched), 'ended_at' => $at->copy()->addMilliseconds($watched),
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function insert(array $rows): int
    {
        $added = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $added += PlaySession::query()->insertOrIgnore($chunk);
        }

        return $added;
    }
}
