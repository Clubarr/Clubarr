<?php

namespace Clubarr\Prometheus;

use App\Analytics\ActivityCollector;
use App\Models\Alert;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Models\User;
use App\Models\WorkflowRun;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin;
use Illuminate\Http\Response;

/**
 * GET /api/v1/plugins/clubarr/prometheus/metrics, for an API key with the
 * scope metrics:read (Authorization: Bearer clb_…). Only numbers Clubarr
 * really has; nothing personal.
 */
final class PrometheusPlugin extends Plugin
{
    public function register(Extensions $extensions): void
    {
        $extensions->apiRoute('GET', 'metrics', 'metrics:read', fn () => new Response($this->metrics(), 200, ['Content-Type' => 'text/plain; version=0.0.4; charset=utf-8']));
    }

    private function metrics(): string
    {
        $lines = [];
        $metric = function (string $name, string $help, string $type, array $samples) use (&$lines) {
            $lines[] = "# HELP clubarr_{$name} {$help}";
            $lines[] = "# TYPE clubarr_{$name} {$type}";
            foreach ($samples as [$labels, $value]) {
                $lines[] = 'clubarr_'.$name.($labels === [] ? '' : '{'.implode(',', array_map(fn ($k, $v) => $k.'="'.addcslashes((string) $v, "\\\"\n").'"', array_keys($labels), $labels)).'}').' '.$value;
            }
        };
        $members = User::query()->where('is_admin', false);
        $metric('members', 'Members, by whether their access is active.', 'gauge', [
            [['state' => 'active'], (clone $members)->whereNull('disabled_at')->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()))->count()],
            [['state' => 'inactive'], (clone $members)->where(fn ($q) => $q->whereNotNull('disabled_at')->orWhere('access_expires_at', '<=', now()))->count()],
        ]);
        $live = ActivityCollector::live();
        $fresh = $live['at'] !== null && strtotime($live['at']) > now()->getTimestamp() - 600;
        if ($fresh) {
            $current = array_filter($live['sessions'], fn ($s) => empty($s['stale']));
            $metric('streams', 'Streams playing now, by how they play.', 'gauge', array_map(fn ($d) => [['decision' => $d], count(array_filter($current, fn ($s) => ($s['decision'] ?? 'unknown') === $d))],
                ['direct_play', 'direct_stream', 'transcode']));
        }
        $servers = MediaServer::query()->where('is_enabled', true)->orderBy('name')->get(['id', 'name', 'type', 'last_error']);
        $metric('server_up', 'Whether each media server answered its last check.', 'gauge', $servers->map(fn ($s) => [['server' => $s->name, 'type' => $s->type->value], $s->last_error === null ? 1 : 0])->all());
        $metric('server_response_ms', 'How long the last check of each media server took.', 'gauge', $servers->map(fn ($s) => [['server' => $s->name],
            (int) (ServerCheck::query()->where('media_server_id', $s->id)->latest('checked_at')->value('response_ms') ?? 0)])->all());
        $metric('workflow_runs_failed_24h', 'Workflow runs that failed in the last 24 hours.', 'gauge', [[[], WorkflowRun::query()->where('status', WorkflowRun::FAILED)->where('dry_run', false)->where('created_at', '>=', now()->subDay())->count()]]);
        $metric('alerts_open', 'Open alerts, by severity.', 'gauge', array_map(fn ($sev) => [['severity' => $sev], Alert::query()->whereIn('status', [Alert::OPEN, Alert::ACKNOWLEDGED])->where('severity', $sev)->count()], Alert::SEVERITIES));

        return implode("\n", $lines)."\n";
    }
}
