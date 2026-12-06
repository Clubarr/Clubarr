<?php

namespace App\Services\Jobs;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One row in job_runs for every queued job that ran: its name and queue,
 * how long it waited and took, and how it ended ("done", "error" when it
 * will be tried again, "failed" when out of tries, "released"). Never the job's data; an
 * error is one cleaned line (JobErrors). Kept 14 days (clubarr:housekeeping).
 * Recording never makes a job fail.
 */
final class JobHistory
{
    public const KEEP_DAYS = 14;

    /** @var array<string, array{start: float, wait: ?int}> */
    private static array $running = [];

    public static function processing(JobProcessing $event): void
    {
        $key = self::key($event->job);
        $created = $event->job->payload()['createdAt'] ?? null;
        self::$running[$key] = ['start' => microtime(true), 'wait' => is_numeric($created) && $event->job->attempts() <= 1
            ? max(0, (int) round((microtime(true) - (float) $created) * 1000)) : null];
    }

    public static function processed(JobProcessed $event): void
    {
        if ($event->job->hasFailed()) {
            return;
        }
        self::write($event->job, $event->job->isReleased() ? 'released' : 'done');
    }

    public static function exception(JobExceptionOccurred $event): void
    {
        // A job out of tries is marked failed before this event: failed() wrote its row.
        if ($event->job->hasFailed()) {
            return;
        }
        self::write($event->job, 'error', JobErrors::summary($event->exception));
    }

    public static function failed(JobFailed $event): void
    {
        self::write($event->job, 'failed', JobErrors::summary($event->exception));
    }

    public static function prune(): int
    {
        return DB::table('job_runs')->where('started_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    private static function write(Job $job, string $status, ?string $error = null): void
    {
        $key = self::key($job);
        $run = self::$running[$key] ?? null;
        unset(self::$running[$key]);
        try {
            $now = now();
            $duration = $run === null ? null : (int) round((microtime(true) - $run['start']) * 1000);

            DB::table('job_runs')->insert([
                'job_id' => mb_substr((string) $job->getJobId(), 0, 64) ?: null,
                'name' => mb_substr(self::name($job), 0, 120),
                'queue' => mb_substr((string) ($job->getQueue() ?: 'default'), 0, 40),
                'status' => $status,
                'attempt' => min(65535, max(1, $job->attempts())),
                'wait_ms' => $run['wait'] ?? null,
                'duration_ms' => $duration,
                'error' => $error,
                'started_at' => $run === null ? $now : $now->copy()->subMilliseconds((int) $duration),
                'finished_at' => $now,
            ]);
        } catch (Throwable) {
            // History is a side note: never let it break the job.
        }
    }

    public static function name(Job $job): string
    {
        return JobErrors::shortName((string) ($job->payload()['displayName'] ?? $job->resolveName()));
    }

    private static function key(Job $job): string
    {
        return $job->getConnectionName().':'.$job->getQueue().':'.$job->getJobId();
    }
}
