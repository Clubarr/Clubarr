<?php

namespace App\Services\Jobs;

use App\Jobs\QueueNames;
use App\Services\Audit;
use App\Services\Health\Heartbeats;
use App\Services\Health\SystemHealth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;

/**
 * The job and queue manager: what runs, waits and failed on the critical,
 * default and bulk queues (database queue, the default), the history of
 * the last 14 days with timings, and safe retries of failed jobs. Shows a
 * job's name, queue, attempts and times, never its data.
 */
final class JobManager
{
    /** At most this many failed jobs are retried at once. */
    public const RETRY_ALL_LIMIT = 100;

    public function database(): bool
    {
        return config('queue.default') === 'database';
    }

    /** @return list<array<string, mixed>> per queue: waiting now, delayed, running, oldest wait, failed */
    public function queues(): array
    {
        $now = now()->getTimestamp();
        $rows = [];
        foreach (QueueNames::all() as $queue) {
            $jobs = $this->database() ? DB::table('jobs')->where('queue', $queue) : null;
            $oldest = $jobs ? (clone $jobs)->whereNull('reserved_at')->where('available_at', '<=', $now)->min('available_at') : null;
            $rows[] = [
                'name' => $queue,
                'waiting' => $jobs ? (clone $jobs)->whereNull('reserved_at')->where('available_at', '<=', $now)->count() : null,
                'delayed' => $jobs ? (clone $jobs)->whereNull('reserved_at')->where('available_at', '>', $now)->count() : null,
                'running' => $jobs ? (clone $jobs)->whereNotNull('reserved_at')->count() : null,
                'oldest_wait_seconds' => $oldest === null ? 0 : $now - (int) $oldest,
                'failed' => DB::table('failed_jobs')->where('queue', $queue)->count(),
                'worker' => $this->worker($queue),
            ];
        }

        return $rows;
    }

    /** @return array{queues: list<string>, last_seen_at: ?string, running: bool} the worker that takes this queue */
    private function worker(string $queue): array
    {
        foreach (SystemHealth::WORKERS as $queues) {
            if (in_array($queue, explode(',', $queues), true)) {
                $at = Heartbeats::last('queue:'.$queues);

                return ['queues' => explode(',', $queues), 'last_seen_at' => $at === null ? null : now()->setTimestamp($at)->toIso8601String(),
                    'running' => $at !== null && $at > now()->getTimestamp() - SystemHealth::STALE];
            }
        }

        return ['queues' => [], 'last_seen_at' => null, 'running' => false];
    }

    /** @return list<array<string, mixed>> jobs running or waiting, running first, oldest first */
    public function current(?string $queue = null, int $limit = 50): array
    {
        if (! $this->database()) {
            return [];
        }
        $now = now()->getTimestamp();

        return DB::table('jobs')->when($queue !== null, fn ($q) => $q->where('queue', $queue))
            ->orderByRaw('CASE WHEN reserved_at IS NULL THEN 1 ELSE 0 END')->orderBy('available_at')->orderBy('id')
            ->limit($limit)->get(['id', 'queue', 'payload', 'attempts', 'reserved_at', 'available_at', 'created_at'])
            ->map(fn (stdClass $job) => [
                'id' => (int) $job->id,
                'queue' => (string) $job->queue,
                'name' => $this->payloadName((string) $job->payload),
                'attempts' => (int) $job->attempts,
                'state' => $job->reserved_at !== null ? 'running' : ((int) $job->available_at > $now ? 'delayed' : 'waiting'),
                'since' => now()->setTimestamp((int) ($job->reserved_at ?? $job->created_at))->toIso8601String(),
                'available_at' => now()->setTimestamp((int) $job->available_at)->toIso8601String(),
            ])->all();
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function failed(?string $queue = null, string $search = '', int $page = 1, int $perPage = 25): array
    {
        $query = DB::table('failed_jobs')->when($queue !== null, fn ($q) => $q->where('queue', $queue))
            ->when($search !== '', fn ($q) => $q->whereLike('payload', '%"displayName":"%'.addcslashes($search, '%_\\').'%'));
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('failed_at')->orderByDesc('id')->forPage(max(1, $page), $perPage)
            ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn (stdClass $job) => [
                'uuid' => (string) $job->uuid,
                'queue' => (string) $job->queue,
                'name' => $this->payloadName((string) $job->payload),
                'attempts' => (int) (json_decode((string) $job->payload, true)['attempts'] ?? 0),
                'error' => JobErrors::fromStored((string) $job->exception),
                'failed_at' => Carbon::parse($job->failed_at)->toIso8601String(),
                'retryable' => $this->retryable((string) $job->payload),
            ])->all();

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return list<array<string, mixed>> */
    public function history(?string $status = null, ?string $queue = null, int $limit = 50): array
    {
        return DB::table('job_runs')->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($queue !== null, fn ($q) => $q->where('queue', $queue))
            ->orderByDesc('started_at')->orderByDesc('id')->limit($limit)
            ->get(['id', 'name', 'queue', 'status', 'attempt', 'wait_ms', 'duration_ms', 'error', 'started_at'])
            ->map(fn (stdClass $run) => [
                'id' => (int) $run->id, 'name' => $run->name, 'queue' => $run->queue, 'status' => $run->status,
                'attempt' => (int) $run->attempt, 'wait_ms' => $run->wait_ms === null ? null : (int) $run->wait_ms,
                'duration_ms' => $run->duration_ms === null ? null : (int) $run->duration_ms, 'error' => $run->error,
                'started_at' => Carbon::parse($run->started_at)->toIso8601String(),
            ])->all();
    }

    /**
     * Timings per job over the last $days: runs, failures, average and slowest
     * (95th percentile) run, average wait. Worked out here, so it is the same
     * on SQLite, PostgreSQL and MariaDB.
     *
     * @return list<array<string, mixed>>
     */
    public function timings(int $days = 7, ?string $queue = null): array
    {
        $runs = DB::table('job_runs')->where('started_at', '>=', now()->subDays($days))
            ->when($queue !== null, fn ($q) => $q->where('queue', $queue))
            ->get(['name', 'queue', 'status', 'duration_ms', 'wait_ms']);

        return $runs->groupBy('name')->map(function ($rows, string $name) {
            $durations = $rows->pluck('duration_ms')->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->sort()->values();
            $waits = $rows->pluck('wait_ms')->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v);

            return [
                'name' => $name,
                'queue' => $rows->pluck('queue')->unique()->count() === 1 ? (string) $rows->first()->queue : null,
                'runs' => $rows->count(),
                'failed' => $rows->where('status', 'failed')->count(),
                'errors' => $rows->whereIn('status', ['error', 'failed'])->count(),
                'avg_ms' => $durations->isEmpty() ? null : (int) round($durations->avg()),
                'p95_ms' => $durations->isEmpty() ? null : $durations[(int) max(0, ceil($durations->count() * 0.95) - 1)],
                'avg_wait_ms' => $waits->isEmpty() ? null : (int) round($waits->avg()),
            ];
        })->sortByDesc('runs')->values()->all();
    }

    /** @return array<string, array{done: int, failed: int}> jobs that ran per day for the last $days days, oldest first, with failures */
    public function daily(int $days = 14): array
    {
        $first = now()->startOfDay()->subDays($days - 1);
        $runs = DB::table('job_runs')->where('started_at', '>=', $first)->get(['status', 'started_at']);
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $out[$first->copy()->addDays($i)->toDateString()] = ['done' => 0, 'failed' => 0];
        }
        foreach ($runs as $run) {
            $day = Carbon::parse($run->started_at)->toDateString();
            if (isset($out[$day])) {
                $out[$day][$run->status === 'failed' ? 'failed' : 'done']++;
            }
        }

        return $out;
    }

    /**
     * Puts a failed job back on its own queue with its attempts reset, once:
     * the row is removed from failed_jobs by queue:retry in the same step, so
     * a second click (or a second admin) finds nothing to retry. Jobs whose
     * class no longer exists are refused.
     */
    public function retry(string $uuid, ?int $actorId = null): void
    {
        $job = DB::table('failed_jobs')->where('uuid', $uuid)->first(['uuid', 'queue', 'payload']);
        if ($job === null) {
            throw new RuntimeException(__('That failed job is not there any more. It may have been retried already.'));
        }
        if (! $this->retryable((string) $job->payload)) {
            throw new RuntimeException(__('This job can\'t be retried: its kind no longer exists in this version.'));
        }
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        if (DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            throw new RuntimeException(__('The job could not be put back on the queue.'));
        }
        Audit::log('job.retried', null, ['job' => $this->payloadName((string) $job->payload), 'queue' => (string) $job->queue], $actorId);
    }

    /** @return int how many were put back (at most RETRY_ALL_LIMIT, oldest first) */
    public function retryAll(?string $queue, ?int $actorId = null): int
    {
        $uuids = DB::table('failed_jobs')->when($queue !== null, fn ($q) => $q->where('queue', $queue))
            ->orderBy('failed_at')->limit(self::RETRY_ALL_LIMIT)->get(['uuid', 'payload'])
            ->filter(fn (stdClass $job) => $this->retryable((string) $job->payload))->pluck('uuid')->all();
        if ($uuids === []) {
            return 0;
        }
        Artisan::call('queue:retry', ['id' => $uuids]);
        $left = DB::table('failed_jobs')->whereIn('uuid', $uuids)->count();
        $done = count($uuids) - $left;
        Audit::log('job.retried_all', null, ['queue' => $queue ?? 'all', 'count' => $done], $actorId);

        return $done;
    }

    public function forget(string $uuid, ?int $actorId = null): bool
    {
        $job = DB::table('failed_jobs')->where('uuid', $uuid)->first(['payload', 'queue']);
        if ($job === null || DB::table('failed_jobs')->where('uuid', $uuid)->delete() !== 1) {
            return false;
        }
        Audit::log('job.forgotten', null, ['job' => $this->payloadName((string) $job->payload), 'queue' => (string) $job->queue], $actorId);

        return true;
    }

    private function retryable(string $payload): bool
    {
        $data = json_decode($payload, true);
        $class = is_array($data) ? (string) ($data['data']['commandName'] ?? '') : '';

        return $class !== '' && class_exists($class);
    }

    private function payloadName(string $payload): string
    {
        $data = json_decode($payload, true);

        return JobErrors::shortName(is_array($data) ? (string) ($data['displayName'] ?? $data['job'] ?? '?') : '?');
    }
}
