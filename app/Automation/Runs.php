<?php

namespace App\Automation;

use App\Jobs\RunWorkflow;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Starts runs. The same idempotency key never starts a second run. */
final class Runs
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function start(Workflow $workflow, string $trigger, ?Model $subject, string $key, array $context = [], int $depth = 0,
        ?WorkflowRun $parent = null, bool $dryRun = false, ?int $startedBy = null, string $status = WorkflowRun::QUEUED): ?WorkflowRun
    {
        $version = $workflow->active_version_id;
        if ($version === null) {
            return null;
        }
        $key = mb_substr('wf:'.$workflow->id.':'.$key, 0, 191);
        if (WorkflowRun::query()->where('idempotency_key', $key)->exists()) {
            return null;
        }
        try {
            // In a savepoint: on PostgreSQL a unique violation would otherwise abort the caller's transaction
            // (Audit::log, and so this, often runs inside one).
            $run = DB::transaction(fn () => WorkflowRun::create([
                'workflow_id' => $workflow->id, 'workflow_version_id' => $version, 'status' => $status, 'trigger' => $trigger,
                'event_id' => $context['event']['id'] ?? null, 'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(),
                'idempotency_key' => $key, 'dry_run' => $dryRun, 'depth' => $depth,
                'parent_run_id' => $parent?->id, 'context' => $context ?: null, 'started_by' => $startedBy,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        if ($status === WorkflowRun::QUEUED) {
            RunWorkflow::dispatch($run->id)->afterCommit();
        }

        return $run;
    }
}
