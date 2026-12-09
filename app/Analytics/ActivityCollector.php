<?php

namespace App\Analytics;

use App\Enums\AccountStatus;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Data\SessionData;
use App\MediaServers\SessionsUnavailable;
use App\Models\ActivitySample;
use App\Models\MediaServer;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\Workflow;
use App\Security\Geo;
use App\Services\Audit;
use App\Services\SiteSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Asks every server that can tell (Jellyfin, Emby, Plex, supported Silo) what plays now,
 * once per interval: keeps the live picture in the cache (the Live page reads
 * only that, never the servers), one play_sessions row per playback and one
 * activity sample per server. A server that fails is left alone for a while,
 * longer after each failure. Optional APIs may report "unsupported" at runtime.
 */
final class ActivityCollector
{
    public const LIVE = 'clubarr:activity:live';

    public const INTERVALS = [30, 60, 120, 300];

    /** Longest a failing server is left alone. */
    private const MAX_BACKOFF = 900;

    public static function interval(): int
    {
        $set = (int) app(SiteSettings::class)->get('analytics_interval');

        return in_array($set, self::INTERVALS, true) ? $set : 60;
    }

    /** @return array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>} */
    public static function live(): array
    {
        $live = Cache::get(self::LIVE);

        return is_array($live) ? $live : ['at' => null, 'servers' => [], 'sessions' => []];
    }

    /** @param array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>} $snapshot */
    public static function fresh(array $snapshot): bool
    {
        $timestamp = is_string($snapshot['at']) ? strtotime($snapshot['at']) : false;

        return $timestamp !== false && $timestamp <= now()->getTimestamp()
            && $timestamp >= now()->getTimestamp() - (self::interval() * 2 + 30);
    }

    /**
     * @param  array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>}  $snapshot
     * @return array{state: string, streams: int|null, source: string|null, fallback: bool}
     */
    public static function observation(MediaServer $server, array $snapshot, bool $fresh): array
    {
        $sample = $snapshot['servers'][$server->id] ?? [];
        $state = match (true) {
            ! $server->is_enabled => 'disabled',
            ! $server->type->can(ReadsSessions::class) => 'unsupported',
            $snapshot['at'] === null => 'unknown',
            ! $fresh => 'stale',
            ($sample['state'] ?? null) === 'unsupported' => 'unsupported',
            ($sample['state'] ?? null) === 'failed' => 'failed',
            ($sample['state'] ?? null) === 'ok' && is_int($sample['streams'] ?? null) && $sample['streams'] >= 0 => 'ok',
            default => 'unknown',
        };

        return ['state' => $state, 'streams' => $state === 'ok' ? (int) $sample['streams'] : null,
            'source' => $state === 'ok' ? ($sample['source'] ?? 'native') : null, 'fallback' => $state === 'ok' && ! empty($sample['fallback'])];
    }

    /** @return array{at: string, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>} */
    public function collect(Carbon $now): array
    {
        $snapshot = ['at' => $now->toIso8601String(), 'servers' => [], 'sessions' => []];
        $previous = self::live();
        $monitoring = new MonitoringSource;
        $emitPlays = Workflow::query()->where('enabled', true)->where('trigger_type', 'event')->where('trigger_key', 'monitoring.play_observed')->exists();
        $newPlays = [];
        foreach (MediaServer::query()->where('is_enabled', true)->orderBy('name')->get() as $server) {
            $state = ['id' => $server->id, 'name' => $server->name, 'type' => $server->type->value];
            $driver = $server->driver();
            if ($server->monitoring_source === 'tracearr') {
                if (! $this->tracearr($snapshot, $state, $server, $monitoring, false)) {
                    $snapshot['servers'][$server->id] = $state + ['state' => 'failed', 'source' => 'tracearr'];
                    $snapshot['sessions'] = [...$snapshot['sessions'], ...$this->stale($previous, $server->id)];
                }

                continue;
            }
            if (! $driver instanceof ReadsSessions) {
                if ($server->monitoring_source === 'auto' && $server->tracearr_server_id !== null && $this->tracearr($snapshot, $state, $server, $monitoring, true)) {
                    continue;
                }
                $snapshot['servers'][$server->id] = $state + ['state' => 'unsupported'];

                continue;
            }
            $backoff = Cache::get('clubarr:activity:backoff:'.$server->id);
            if (is_array($backoff) && $backoff['until'] > $now->getTimestamp()) {
                if ($server->monitoring_source === 'auto' && $server->tracearr_server_id !== null && $this->tracearr($snapshot, $state, $server, $monitoring, true)) {
                    continue;
                }
                $snapshot['servers'][$server->id] = $state + ['state' => $backoff['state'] ?? 'failed', 'error' => $backoff['error'], 'failures' => $backoff['failures'], 'retryAt' => Carbon::createFromTimestamp($backoff['until'])->toIso8601String()];
                $snapshot['sessions'] = [...$snapshot['sessions'], ...$this->stale($previous, $server->id)];

                continue;
            }
            try {
                $sessions = $driver->sessions();
                Cache::forget('clubarr:activity:backoff:'.$server->id);
            } catch (Throwable $e) {
                $failures = (int) (is_array($backoff) ? $backoff['failures'] : 0) + 1;
                $wait = min(self::MAX_BACKOFF, self::interval() * 2 ** ($failures - 1));
                $error = mb_substr($e->getMessage(), 0, 200);
                $status = $e instanceof SessionsUnavailable ? 'unsupported' : 'failed';
                Cache::put('clubarr:activity:backoff:'.$server->id, ['state' => $status, 'failures' => $failures, 'until' => $now->getTimestamp() + $wait, 'error' => $error], now()->addDay());
                if ($server->monitoring_source === 'auto' && $server->tracearr_server_id !== null && $this->tracearr($snapshot, $state, $server, $monitoring, true)) {
                    continue;
                }
                $snapshot['servers'][$server->id] = $state + ['state' => $status, 'error' => $error, 'failures' => $failures];
                $snapshot['sessions'] = [...$snapshot['sessions'], ...$this->stale($previous, $server->id)];

                continue;
            }
            $members = $this->members($server);
            $newPlays = [...$newPlays, ...$this->record($server, $sessions, $members, $now, $emitPlays)];
            $snapshot['servers'][$server->id] = $state + ['state' => 'ok', 'streams' => count($sessions), 'source' => 'native', 'fallback' => false];
            foreach ($sessions as $session) {
                $snapshot['sessions'][] = ['serverId' => $server->id, 'server' => $server->name, 'serverType' => $server->type->value,
                    'memberId' => $members[$session->userId ?? ''] ?? null] + $session->toArray();
            }
        }
        Cache::put(self::LIVE, $snapshot, now()->addMinutes(10));
        Cache::put('clubarr:activity:collected_at', $now->getTimestamp(), now()->addDay());
        foreach ($snapshot['servers'] as $id => $state) {
            $before = $previous['servers'][$id] ?? [];
            if (($before['state'] ?? null) === 'ok' && $state['state'] === 'ok' && isset($before['source'], $state['source']) && $before['source'] !== $state['source']) {
                $server = MediaServer::query()->find($id);
                if ($server !== null) {
                    Audit::log('monitoring.source_changed', $server, ['from' => $before['source'], 'to' => $state['source'], 'fallback' => ! empty($state['fallback'])]);
                }
            }
        }

        if ($newPlays !== []) {
            $users = User::query()->whereIn('id', array_column($newPlays, 'user_id'))->where('is_admin', false)->get()->keyBy('id');
            foreach ($newPlays as $play) {
                $member = $users->get($play['user_id']);
                if ($member !== null) {
                    Audit::log('monitoring.play_observed', $member, ['server_id' => $play['server_id'], 'play_id' => $play['play_id'], 'source' => 'native']);
                }
            }
        }

        return $snapshot;
    }

    /**
     * Tracearr exposes a different playback ID and display identity. It can
     * supply current observations, but only finalized history is imported.
     * No additional play, device, member attribution or control is inferred.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $state
     */
    private function tracearr(array &$snapshot, array $state, MediaServer $server, MonitoringSource $monitoring, bool $fallback): bool
    {
        try {
            $sessions = $monitoring->tracearr($server);
        } catch (Throwable) {
            return false;
        }
        $snapshot['servers'][$server->id] = $state + ['state' => 'ok', 'streams' => count($sessions), 'source' => 'tracearr', 'fallback' => $fallback];
        foreach ($sessions as $session) {
            $snapshot['sessions'][] = ['serverId' => $server->id, 'server' => $server->name, 'serverType' => $server->type->value, 'memberId' => null] + $session->toArray();
        }

        return true;
    }

    /**
     * What was last seen on a server that did not answer now, marked stale (never shown as current).
     *
     * @param  array<string, mixed>  $previous
     * @return list<array<string, mixed>>
     */
    private function stale(array $previous, int $server): array
    {
        return array_values(array_map(fn (array $old) => ['stale' => true] + $old,
            array_filter($previous['sessions'] ?? [], fn (array $old) => ($old['serverId'] ?? null) === $server)));
    }

    /**
     * The member's media device: made the first time it plays, its last address and time kept fresh.
     *
     * @param  array<string, mixed>  $fields
     */
    private function device(MediaServer $server, array $fields, bool $newPlay, Carbon $now): void
    {
        $key = MemberDevice::keyFor($server->id, $fields['device_id'], $fields['client'], $fields['device']);
        $device = MemberDevice::query()->firstOrNew(['user_id' => $fields['user_id'], 'device_key' => $key],
            ['media_server_id' => $server->id, 'first_seen_at' => $now, 'plays' => 0]);
        $device->fill(['name' => $fields['device'], 'client' => $fields['client'], 'platform' => $fields['platform'], 'last_seen_at' => $now]
            + ($fields['ip'] !== null ? ['last_ip' => $fields['ip'], 'last_country' => $fields['country']] : []));
        if ($newPlay) {
            $device->plays++;
        }
        // A write per device every few minutes at most, not every tick.
        if ($device->exists && ! $newPlay && ! $device->isDirty(['last_ip', 'name', 'client', 'platform']) && $device->getOriginal('last_seen_at') !== null
            && Carbon::parse($device->getOriginal('last_seen_at'))->gt($now->copy()->subMinutes(5))) {
            return;
        }
        $device->save();
    }

    /** @return array<string, int> remote user id => member id */
    private function members(MediaServer $server): array
    {
        $members = [];
        foreach (ServerAccount::query()->where('media_server_id', $server->id)->whereNotNull('remote_id')->get(['user_id', 'remote_id', 'status'])->groupBy('remote_id') as $id => $accounts) {
            $account = $accounts->first();
            if ($accounts->count() === 1 && $account !== null && $account->status === AccountStatus::Active) {
                $members[$id] = $account->user_id;
            }
        }

        return $members;
    }

    /**
     * @param  list<SessionData>  $sessions
     * @param  array<string, int>  $members
     * @return list<array{user_id: int, server_id: int, play_id: int}>
     */
    private function record(MediaServer $server, array $sessions, array $members, Carbon $now, bool $emitPlays): array
    {
        return DB::transaction(function () use ($server, $sessions, $members, $now, $emitPlays) {
            $newPlays = [];
            $open = PlaySession::query()->where('media_server_id', $server->id)->where('source', PlaySession::SOURCE_LIVE)->whereNull('ended_at')->get()->keyBy('session_key');
            $finalized = $server->type->value === 'silo' ? PlaySession::query()->where('media_server_id', $server->id)->where('source', 'history')->whereIn('session_key', array_map(fn (SessionData $s) => $s->key, $sessions))->pluck('session_key')->all() : [];
            $seen = [];
            foreach ($sessions as $session) {
                $seen[$session->key] = true;
                if (in_array($session->key, $finalized, true)) {
                    continue; // An already-finalized exact Silo attempt is not a new play.
                }
                $fields = [
                    'remote_user' => $session->username === null ? null : mb_substr($session->username, 0, 120), 'title' => mb_substr($session->title ?: '?', 0, 250),
                    'show' => $session->show === null ? null : mb_substr($session->show, 0, 250), 'episode' => $session->episode === null ? null : mb_substr($session->episode, 0, 250),
                    'media_type' => $session->type === null ? null : mb_substr($session->type, 0, 20), 'poster_ref' => $session->posterRef === null ? null : mb_substr($session->posterRef, 0, 200),
                    'library' => $session->library === null ? null : mb_substr($session->library, 0, 120), 'client' => $session->client === null ? null : mb_substr($session->client, 0, 80),
                    'device' => $session->device === null ? null : mb_substr($session->device, 0, 120), 'platform' => $session->platform === null ? null : mb_substr($session->platform, 0, 80),
                    'decision' => $session->decision, 'transcode_reason' => $session->transcodeReason, 'hardware' => $session->hardware,
                    'video_codec' => $session->videoCodec === null ? null : mb_substr($session->videoCodec, 0, 30), 'audio_codec' => $session->audioCodec === null ? null : mb_substr($session->audioCodec, 0, 30),
                    'height' => $session->height, 'bitrate_kbps' => $session->bitrateKbps, 'bandwidth_kbps' => $session->bandwidthKbps,
                    'duration_ms' => $session->durationMs, 'position_ms' => $session->positionMs, 'last_seen_at' => $now,
                    'user_id' => $members[$session->userId ?? ''] ?? null,
                    'ip' => $session->ip, 'local' => $session->local, 'country' => Geo::country($session->ip),
                    'device_id' => $session->deviceId, 'control_id' => $session->controlId,
                ];
                $row = $open->get($session->key);
                if ($fields['user_id'] !== null) {
                    $this->device($server, $fields, $row === null, $now);
                }
                if ($row === null) {
                    $created = PlaySession::query()->create($fields + ['media_server_id' => $server->id, 'source' => PlaySession::SOURCE_LIVE, 'session_key' => $session->key,
                        'started_at' => $now, 'watched_ms' => 0, 'peak_bandwidth_kbps' => $session->bandwidthKbps ?? $session->bitrateKbps]);
                    if ($emitPlays && $created->user_id !== null) {
                        $newPlays[] = ['user_id' => $created->user_id, 'server_id' => $server->id, 'play_id' => $created->id];
                    }

                    continue;
                }
                // Watched time: the wall clock while it played, never more than a few intervals at once (a missed tick is not a play).
                $elapsed = min(self::interval() * 3, max(0, $now->getTimestamp() - $row->last_seen_at->getTimestamp())) * 1000;
                $row->fill($fields + ['watched_ms' => (int) $row->watched_ms + ($session->state === 'paused' ? 0 : $elapsed),
                    'peak_bandwidth_kbps' => max((int) $row->peak_bandwidth_kbps, (int) ($session->bandwidthKbps ?? $session->bitrateKbps))])->save();
            }
            // Ended only when missing for two intervals: one empty answer (a restart, a busy server) does not split a play in two.
            foreach ($open as $key => $row) {
                if (! isset($seen[$key]) && $row->last_seen_at->getTimestamp() < $now->getTimestamp() - 2 * self::interval()) {
                    $row->forceFill(['ended_at' => $row->last_seen_at])->save();
                }
            }
            $count = fn (string $decision) => count(array_filter($sessions, fn (SessionData $s) => $s->decision === $decision));
            ActivitySample::query()->create(['media_server_id' => $server->id, 'sampled_at' => $now, 'streams' => count($sessions),
                'transcodes' => $count(SessionData::TRANSCODE), 'direct_streams' => $count(SessionData::DIRECT_STREAM), 'direct_plays' => $count(SessionData::DIRECT_PLAY),
                'bandwidth_kbps' => array_sum(array_map(fn (SessionData $s) => (int) ($s->bandwidthKbps ?? $s->bitrateKbps), $sessions))]);

            return $newPlays;
        });
    }
}
