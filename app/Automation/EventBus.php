<?php

namespace App\Automation;

use App\Automation\Nodes\Triggers\EventTrigger;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Log;

/**
 * Audit entries are the events workflows start from. While a run acts, the
 * entries its actions write carry that run, so a workflow they start is one
 * level deeper; past Limits::MAX_DEPTH nothing more starts, and a workflow
 * never starts itself.
 */
final class EventBus
{
    private static ?WorkflowRun $current = null;

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function within(WorkflowRun $run, callable $work): mixed
    {
        $previous = self::$current;
        self::$current = $run;
        try {
            return $work();
        } finally {
            self::$current = $previous;
        }
    }

    public static function current(): ?WorkflowRun
    {
        return self::$current;
    }

    public function __construct(private Runs $runs) {}

    public function record(AuditLog $entry): void
    {
        $workflows = Workflow::query()->where('enabled', true)->where('trigger_type', 'event')->where('trigger_key', $entry->action)->get();
        if ($workflows->isEmpty()) {
            return;
        }
        $parent = self::$current;
        $depth = $parent === null ? 0 : $parent->depth + 1;
        if ($depth > Limits::MAX_DEPTH) {
            Log::warning('Workflow chain too deep; not started', ['action' => $entry->action, 'run' => $parent->id]);

            return;
        }
        $subject = $this->subject($entry);
        foreach ($workflows as $workflow) {
            if ($parent !== null && $parent->workflow_id === $workflow->id) {
                continue;
            }
            $this->runs->start($workflow, 'event', $subject, 'event:'.$entry->id,
                ['event' => ['id' => $entry->id, 'action' => $entry->action, 'meta' => $entry->meta ?? []]], $depth, $parent);
        }
    }

    private function subject(AuditLog $entry): ?Model
    {
        if (in_array($entry->action, EventTrigger::BY_ACTOR, true)) {
            return $entry->actor_id === null ? null : User::query()->find($entry->actor_id);
        }
        if ($entry->subject_type === null || $entry->subject_id === null) {
            return null;
        }
        $class = Relation::getMorphedModel($entry->subject_type) ?? $entry->subject_type;

        return class_exists($class) ? $class::query()->find($entry->subject_id) : null;
    }
}
