<?php

namespace App\Jobs;

use App\Automation\Executor;
use App\Automation\Limits;
use App\Models\WorkflowRun;
use App\Models\WorkflowRunStep;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Takes a run as far as it can go now. Only one worker holds a run at a
 * time, and at most Limits::concurrency() runs go at once; a run that finds
 * no free place waits in the queue. Only the run's id is queued.
 */
class RunWorkflow implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 300;

    public function __construct(public int $runId)
    {
        $this->onQueue(QueueNames::DEFAULT);
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(Executor $executor): void
    {
        $own = Cache::lock('clubarr:workflow-run:'.$this->runId, $this->timeout + 30);
        if (! $own->get()) {
            return;
        }
        $slot = $this->slot();
        if ($slot === null) {
            $own->release();
            $this->release(15);

            return;
        }
        try {
            $run = WorkflowRun::query()->with('version', 'workflow')->find($this->runId);
            if ($run !== null) {
                $executor->advance($run);
            }
        } finally {
            $slot->release();
            $own->release();
        }
    }

    private function slot(): ?Lock
    {
        for ($i = 0; $i < Limits::concurrency(); $i++) {
            $lock = Cache::lock('clubarr:workflow-slot:'.$i, $this->timeout + 30);
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    /** The worker gave up (timeout, crash): the step that was running is tried again later. */
    public function failed(?Throwable $error): void
    {
        DB::transaction(function (): void {
            $run = WorkflowRun::query()->lockForUpdate()->find($this->runId);
            if ($run === null || $run->status !== WorkflowRun::RUNNING) {
                return;
            }
            $step = $run->steps()->where('status', 'running')->first();
            $at = now()->addSeconds(Limits::backoff(max(1, $step->attempt ?? 1)));
            if (WorkflowRun::query()->whereKey($run->id)->where('status', WorkflowRun::RUNNING)
                ->update(['status' => WorkflowRun::WAITING, 'resume_at' => $at]) !== 1) {
                return;
            }
            $step?->forceFill(['status' => WorkflowRunStep::RETRYING, 'error' => __('The step took too long or the worker stopped.'), 'next_attempt_at' => $at])->save();
        });
    }
}
