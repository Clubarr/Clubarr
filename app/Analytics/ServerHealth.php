<?php

namespace App\Analytics;

use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Services\Health\Heartbeats;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;

/**
 * Every media server's health from Clubarr's own checks (every 5 minutes):
 * answering, how fast, uptime, version, last sync, errors, status changes,
 * and what plays now. CPU, memory, GPU and disks are not shown: no
 * integration reports them (a future MonitorSource could).
 */
final class ServerHealth
{
    /** @return array<string, mixed> */
    public function overview(): array
    {
        $live = ActivityCollector::live();
        $fresh = ActivityCollector::fresh($live);

        return [
            'servers' => MediaServer::query()->orderBy('name')->get()->map(fn (MediaServer $s) => $this->server($s, $live, $fresh))->all(),
            'integrations' => IntegrationHealth::all(),
            'changes' => AuditLog::query()->whereIn('action', ['server.up', 'server.down'])->where('id', '>', (int) app(SiteSettings::class)->get('internal_health_changes_after_id', '0'))->latest('id')->limit(30)->get(['action', 'subject_id', 'meta', 'created_at'])
                ->map(fn (AuditLog $e) => ['server' => (int) $e->subject_id, 'up' => $e->action === 'server.up', 'error' => $e->meta['error'] ?? null, 'at' => $e->created_at->toIso8601String()])->all(),
            'collectedAt' => $fresh ? $live['at'] : null,
        ];
    }

    /** Hide previous status changes in this view without deleting audit events or uptime checks. */
    public function clearChanges(): void
    {
        $settings = app(SiteSettings::class);
        $latest = (int) AuditLog::query()->whereIn('action', ['server.up', 'server.down'])->max('id');
        $settings->set(['internal_health_changes_after_id' => (string) max($latest, (int) $settings->get('internal_health_changes_after_id', '0'))]);
    }

    /**
     * @param  array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>}  $live
     * @return array<string, mixed>
     */
    private function server(MediaServer $s, array $live, bool $fresh): array
    {
        $checks = ServerCheck::query()->where('media_server_id', $s->id);
        $latest = (clone $checks)->latest('checked_at')->first();
        $sync = Heartbeats::last('sync:'.$s->id);
        $observation = ActivityCollector::observation($s, $live, $fresh);
        $status = match (true) {
            ! $s->is_enabled => 'off',
            $s->last_error !== null => 'fail',
            $s->last_checked_at === null => 'unknown',
            $s->last_checked_at->lt(now()->subMinutes(15)) => 'stale',
            default => 'ok',
        };

        return [
            'id' => $s->id, 'name' => $s->name, 'type' => $s->type->value, 'enabled' => $s->is_enabled,
            'status' => $status,
            'version' => $s->settings['version'] ?? null, 'error' => $s->last_error, 'checkedAt' => $s->last_checked_at?->toIso8601String(),
            'responseMs' => $status === 'ok' && $latest !== null && $latest->up && $latest->checked_at->gte(now()->subMinutes(15)) ? $latest->response_ms : null,
            'avgResponseMs' => ($avg = (clone $checks)->where('checked_at', '>=', now()->subDay())->whereNotNull('response_ms')->avg('response_ms')) === null ? null : (int) round((float) $avg),
            'uptime' => ['24h' => $this->uptime($s, 1), '7d' => ServerCheck::uptime($s, 7), '30d' => ServerCheck::uptime($s, 30)],
            'syncedAt' => $sync === null ? null : now()->setTimestamp($sync)->toIso8601String(),
            'sessions' => $observation['streams'],
            'collection' => $observation['state'],
            'latency' => (clone $checks)->where('checked_at', '>=', now()->subDays(7))->whereNotNull('response_ms')
                ->selectRaw(Sql::hourBucket('checked_at').' as label, avg(response_ms) as ms, min(case when up then 1 else 0 end) as up')->groupBy('label')->orderBy('label')->toBase()->get()
                ->map(fn ($r) => ['label' => (string) $r->label, 'ms' => (int) round((float) $r->ms), 'up' => (bool) $r->up])->all(),
            'errors' => (clone $checks)->where('up', false)->latest('checked_at')->limit(10)->get(['checked_at', 'error'])
                ->map(fn (ServerCheck $c) => ['at' => $c->checked_at->toIso8601String(), 'error' => $c->error])->all(),
        ];
    }

    private function uptime(MediaServer $s, int $days): ?float
    {
        return ServerCheck::uptime($s, $days);
    }
}
