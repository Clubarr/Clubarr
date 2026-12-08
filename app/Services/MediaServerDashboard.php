<?php

namespace App\Services;

use App\Analytics\ActivityCollector;
use App\Analytics\Sql;
use App\Automation\Capabilities;
use App\MediaServers\Data\SessionData;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Models\User;
use App\Support\AdminRole;
use App\Support\Permission;

/** One server's stored observations; no remote reads or mutations. */
final class MediaServerDashboard
{
    /** @return array<string, mixed> */
    public function for(User $admin, MediaServer $server): array
    {
        $canViewLive = AdminRole::can($admin, Permission::STATISTICS_LIVE);
        $snapshot = $canViewLive ? ActivityCollector::live() : ['at' => null, 'servers' => [], 'sessions' => []];
        $row = app(MediaServerOverview::class)->detail($server, $snapshot, $canViewLive);
        $activity = null;
        if ($row['activityState'] === 'ok') {
            $sessions = collect($snapshot['sessions'])->filter(fn ($session) => ($session['serverId'] ?? null) === $server->id && empty($session['stale']));
            $decisions = $sessions->countBy(fn ($session) => match ($session['decision'] ?? null) {
                SessionData::DIRECT_PLAY => 'directPlay',
                SessionData::DIRECT_STREAM => 'directStream',
                SessionData::TRANSCODE => 'transcode',
                default => 'unknown',
            });
            // Do not infer the decision of a stream without a matching session.
            $activity = $sessions->count() === $row['streams'] ? [
                'directPlay' => $decisions->get('directPlay', 0),
                'directStream' => $decisions->get('directStream', 0),
                'transcode' => $decisions->get('transcode', 0),
                'unknown' => $decisions->get('unknown', 0),
                'at' => $snapshot['at'],
            ] : null;
        }

        return [
            'server' => $row,
            'libraries' => $server->libraries()->limit(100)->get(['name', 'kind'])->map(fn ($library) => [
                'name' => $library->name, 'kind' => $library->kind,
            ])->all(),
            'capabilities' => array_map(fn ($key) => Capabilities::LABELS[$key], Capabilities::for($server)),
            'health' => AdminRole::can($admin, Permission::SYSTEM) ? $this->health($server) : null,
            'activity' => $activity,
            'links' => [
                'settings' => route('filament.admin.studio.servers.edit', $server),
                'users' => route('filament.admin.studio.servers.accounts', $server),
                'libraries' => route('filament.admin.studio.servers.libraries', $server),
                'requests' => AdminRole::can($admin, Permission::INTEGRATIONS)
                    ? route('filament.admin.studio.requests.settings', ['server' => $server->id]) : null,
                'health' => AdminRole::can($admin, Permission::SYSTEM) ? route('filament.admin.studio.analytics.servers') : null,
                'live' => $canViewLive ? route('filament.admin.studio.analytics.live', ['server' => $server->id]) : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function health(MediaServer $server): array
    {
        $checks = ServerCheck::query()->where('media_server_id', $server->id);
        $start = now()->startOfHour()->subHours(23);
        $buckets = (clone $checks)->where('checked_at', '>=', $start)->where('checked_at', '<=', now())
            ->selectRaw(Sql::hourBucket('checked_at').' as label, avg(case when up then response_ms else null end) as ms, min(case when up then 1 else 0 end) as up, count(*) as samples')
            ->groupBy('label')->toBase()->get()->keyBy('label');
        $latency = [];
        for ($i = 0; $i < 24; $i++) {
            $label = $start->copy()->addHours($i)->format('Y-m-d H:00');
            $point = $buckets->get($label);
            $latency[] = [
                'label' => $label, 'ms' => $point?->ms === null ? null : (int) round((float) $point->ms),
                'up' => $point === null ? null : (bool) $point->up,
            ];
        }

        return [
            'samples' => (int) $buckets->sum('samples'),
            'latency' => $latency,
            'uptime' => [
                '24h' => ServerCheck::uptime($server, 1),
                '7d' => ServerCheck::uptime($server, 7),
                '30d' => ServerCheck::uptime($server, 30),
            ],
            'failures' => (clone $checks)->where('up', false)->latest('checked_at')->limit(10)->get(['checked_at'])
                ->map(fn (ServerCheck $check) => ['at' => $check->checked_at->toIso8601String()])->all(),
        ];
    }
}
