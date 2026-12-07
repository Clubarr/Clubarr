<?php

namespace App\Analytics;

use App\Models\Alert;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Models\WorkflowRun;
use App\Services\Audit;
use App\Services\Health\Heartbeats;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use Illuminate\Support\Carbon;

/**
 * Checks the thresholds an admin set (Alert center) every minute and keeps
 * one alert per problem while it lasts: opened once (then only counted),
 * resolved by itself when the problem is gone, not opened again within its
 * cooldown. Opening and resolving are audit entries, so the admin alert
 * channels and workflows (Phase 5) carry the notifications: there is no
 * second rule engine.
 */
final class Monitor
{
    /** rule => [label, default threshold, unit, default severity] */
    public const RULES = [
        'server_offline' => ['A media server does not answer', 10, 'minutes', 'critical'],
        'slow_response' => ['A media server answers slowly', 3000, 'ms', 'warning'],
        'integration_errors' => ['An integration keeps failing', 15, 'minutes', 'warning'],
        'automation_failures' => ['Workflows fail', 3, 'failures in an hour', 'warning'],
        'many_streams' => ['Unusually many streams at once', 20, 'streams', 'info'],
        'many_transcodes' => ['Many transcodes at once', 6, 'transcodes', 'warning'],
        'sync_stale' => ['A server has not synced', 90, 'minutes', 'warning'],
        'collection_failed' => ['Statistics can\'t be collected from a server', 3, 'failures in a row', 'warning'],
    ];

    /** @return array<string, array{enabled: bool, threshold: int, severity: string, cooldown: int}> */
    public static function rules(): array
    {
        $saved = json_decode((string) app(SiteSettings::class)->get('alert_rules'), true);
        $saved = is_array($saved) ? $saved : [];
        $rules = [];
        foreach (self::RULES as $key => [, $threshold, , $severity]) {
            $mine = is_array($saved[$key] ?? null) ? $saved[$key] : [];
            $rules[$key] = [
                'enabled' => (bool) ($mine['enabled'] ?? true),
                'threshold' => max(1, (int) ($mine['threshold'] ?? $threshold)),
                'severity' => in_array($mine['severity'] ?? null, Alert::SEVERITIES, true) ? $mine['severity'] : $severity,
                'cooldown' => max(0, min(1440, (int) ($mine['cooldown'] ?? 30))),
            ];
        }

        return $rules;
    }

    /** @return array{opened: int, resolved: int, open: int} */
    public function run(Carbon $now): array
    {
        $rules = self::rules();
        $found = [];
        foreach ($rules as $rule => $set) {
            if ($set['enabled']) {
                foreach ($this->check($rule, $set['threshold'], $now) as $fingerprint => $problem) {
                    $found[$rule.':'.$fingerprint] = ['rule' => $rule] + $problem;
                }
            }
        }
        $opened = 0;
        foreach ($found as $fingerprint => $problem) {
            $opened += $this->raise($fingerprint, $problem, $rules[$problem['rule']], $now) ? 1 : 0;
        }
        $resolved = 0;
        foreach (Alert::query()->whereIn('status', [Alert::OPEN, Alert::ACKNOWLEDGED])->get() as $alert) {
            if (! isset($found[$alert->fingerprint])) {
                $alert->forceFill(['status' => Alert::RESOLVED, 'resolved_at' => $now])->save();
                Audit::log('alert.resolved', null, ['alert' => $alert->id, 'rule' => $alert->rule, 'severity' => $alert->severity, 'title' => $alert->title], null);
                $resolved++;
            }
        }

        return ['opened' => $opened, 'resolved' => $resolved, 'open' => Alert::query()->whereIn('status', [Alert::OPEN, Alert::ACKNOWLEDGED])->count()];
    }

    /**
     * @param  array{rule: string, title: string, detail?: string|null, meta?: array<string, mixed>}  $problem
     * @param  array{enabled: bool, threshold: int, severity: string, cooldown: int}  $set
     */
    private function raise(string $fingerprint, array $problem, array $set, Carbon $now): bool
    {
        $open = Alert::query()->where('fingerprint', $fingerprint)->whereIn('status', [Alert::OPEN, Alert::ACKNOWLEDGED])->first();
        if ($open !== null) {
            $open->forceFill(['last_seen_at' => $now, 'count' => $open->count + 1, 'detail' => $problem['detail'] ?? $open->detail])->save();

            return false;
        }
        $recent = Alert::query()->where('fingerprint', $fingerprint)->where('resolved_at', '>', $now->copy()->subMinutes($set['cooldown']))->exists();
        if ($recent) {
            return false; // it just went away: wait out the cooldown before calling it a new problem
        }
        $alert = Alert::query()->create(['rule' => $problem['rule'], 'fingerprint' => $fingerprint, 'severity' => $set['severity'], 'status' => Alert::OPEN,
            'title' => mb_substr($problem['title'], 0, 200), 'detail' => isset($problem['detail']) ? mb_substr((string) $problem['detail'], 0, 500) : null,
            'meta' => $problem['meta'] ?? null, 'opened_at' => $now, 'last_seen_at' => $now]);
        Audit::log('alert.opened', null, ['alert' => $alert->id, 'rule' => $alert->rule, 'severity' => $alert->severity, 'title' => $alert->title, 'detail' => $alert->detail], null);

        return true;
    }

    /** @return array<string, array{title: string, detail?: string|null, meta?: array<string, mixed>}> fingerprint => problem */
    private function check(string $rule, int $threshold, Carbon $now): array
    {
        $servers = fn () => MediaServer::query()->where('is_enabled', true)->get(['id', 'name', 'type', 'last_error', 'last_checked_at']);

        return match ($rule) {
            'server_offline' => $servers()->filter(fn (MediaServer $s) => $s->last_error !== null
                && ! ServerCheck::query()->where('media_server_id', $s->id)->where('up', true)->where('checked_at', '>', $now->copy()->subMinutes($threshold))->exists()
                && ServerCheck::query()->where('media_server_id', $s->id)->where('checked_at', '<=', $now->copy()->subMinutes($threshold))->exists())
                ->mapWithKeys(fn (MediaServer $s) => ['server:'.$s->id => ['title' => __(':server does not answer', ['server' => $s->name]), 'detail' => $s->last_error, 'meta' => ['server' => $s->id]]])->all(),
            'slow_response' => $servers()->mapWithKeys(function (MediaServer $s) use ($threshold) {
                $last = ServerCheck::query()->where('media_server_id', $s->id)->where('up', true)->whereNotNull('response_ms')->latest('checked_at')->limit(3)->pluck('response_ms');
                $avg = $last->count() === 3 ? (int) $last->avg() : 0;

                return $avg > $threshold ? ['server:'.$s->id => ['title' => __(':server answers slowly', ['server' => $s->name]), 'detail' => __('About :ms ms over the last three checks.', ['ms' => $avg]), 'meta' => ['server' => $s->id, 'ms' => $avg]]] : [];
            })->all(),
            'integration_errors' => collect(IntegrationHealth::all())->filter(fn (array $i) => $i['status'] === 'fail'
                && ($i['last_failure_at'] ?? 0) > $now->getTimestamp() - 600 && ($i['last_success_at'] ?? 0) < $now->getTimestamp() - $threshold * 60)
                ->mapWithKeys(fn (array $i) => ['integration:'.sha1($i['name'].'|'.$i['host']) => ['title' => __(':name keeps failing', ['name' => $i['name']]), 'detail' => $i['last_error'] ?? null, 'meta' => ['integration' => $i['name']]]])->all(),
            'automation_failures' => ($n = WorkflowRun::query()->where('status', WorkflowRun::FAILED)->where('dry_run', false)->where('finished_at', '>', $now->copy()->subHour())->count()) >= $threshold
                ? ['workflows' => ['title' => trans_choice(':count workflow run failed in the last hour|:count workflow runs failed in the last hour', $n), 'meta' => ['failed' => $n]]] : [],
            'many_streams' => ($streams = $this->liveCount(fn () => true)) >= $threshold
                ? ['streams' => ['title' => trans_choice(':count stream at once|:count streams at once', $streams), 'meta' => ['streams' => $streams]]] : [],
            'many_transcodes' => ($transcodes = $this->liveCount(fn (array $s) => ($s['decision'] ?? null) === 'transcode')) >= $threshold
                ? ['transcodes' => ['title' => trans_choice(':count transcode at once|:count transcodes at once', $transcodes), 'meta' => ['transcodes' => $transcodes]]] : [],
            'sync_stale' => $servers()->filter(fn (MediaServer $s) => ($at = Heartbeats::last('sync:'.$s->id)) !== null && $at < $now->getTimestamp() - $threshold * 60)
                ->mapWithKeys(fn (MediaServer $s) => ['server:'.$s->id => ['title' => __(':server has not synced for a while', ['server' => $s->name]), 'meta' => ['server' => $s->id]]])->all(),
            'collection_failed' => collect(ActivityCollector::live()['servers'])->filter(fn (array $s) => ($s['state'] ?? null) === 'failed' && ($s['failures'] ?? $threshold) >= $threshold)
                ->mapWithKeys(fn (array $s) => ['server:'.$s['id'] => ['title' => __('Statistics can\'t be read from :server', ['server' => $s['name']]), 'detail' => $s['error'] ?? null, 'meta' => ['server' => $s['id']]]])->all(),
            default => [],
        };
    }

    /** @param callable(array<string, mixed>): bool $filter */
    private function liveCount(callable $filter): int
    {
        $live = ActivityCollector::live();
        if ($live['at'] === null || strtotime($live['at']) < now()->getTimestamp() - 600) {
            return 0; // no fresh picture: no claim about streams
        }

        return count(array_filter($live['sessions'], fn (array $s) => empty($s['stale']) && $filter($s)));
    }
}
