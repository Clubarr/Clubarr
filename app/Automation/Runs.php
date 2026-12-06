<?php

namespace App\Automation;

use App\Jobs\RunWorkflow;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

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
        try {
            $run = WorkflowRun::create([
                'workflow_id' => $workflow->id, 'workflow_version_id' => $version, 'status' => $status, 'trigger' => $trigger,
                'event_id' => $context['event']['id'] ?? null, 'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(),
                'idempotency_key' => mb_substr('wf:'.$workflow->id.':'.$key, 0, 191), 'dry_run' => $dryRun, 'depth' => $depth,
                'parent_run_id' => $parent?->id, 'context' => $context ?: null, 'started_by' => $startedBy,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        if ($status === WorkflowRun::QUEUED) {
            RunWorkflow::dispatch($run->id)->afterCommit();
        }

        return $run;
    }
}
