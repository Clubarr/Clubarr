<?php

namespace App\Automation;

use App\Automation\Nodes\Triggers\EventTrigger;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Plugins\PluginHooks;
use App\Security\LoginEvents;
use App\Services\Audit;
use App\Services\Webhooks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
        app(PluginHooks::class)->dispatch($entry);
        Webhooks::fromAudit($entry);
        LoginEvents::fromAudit($entry);

        $workflows = Workflow::query()->where('enabled', true)->where('trigger_type', 'event')->where('trigger_key', $entry->action)->with('activeVersion')->get();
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
            $context = ['event' => ['id' => $entry->id, 'action' => $entry->action, 'meta' => $entry->meta ?? []]];
            $sweep = $this->sweep($workflow);
            $this->runs->start($workflow, 'event', $subject, 'event:'.$entry->id, $sweep === null ? $context : $context + ['sweep' => $sweep], $depth, $parent,
                status: $sweep === null ? WorkflowRun::QUEUED : WorkflowRun::AWAITING_APPROVAL);
        }
    }

    /**
     * Many events at once (a bulk change, a sync) for a workflow that takes
     * access away: past the sweep limit within 10 minutes, the rest wait for
     * approval together, as a scheduled sweep does.
     */
    private function sweep(Workflow $workflow): ?string
    {
        $graph = Graph::from($workflow->activeVersion->graph ?? []);
        if (! app(Scheduler::class)->destructive($graph)) {
            return null;
        }
        $recent = WorkflowRun::query()->where('workflow_id', $workflow->id)->where('trigger', 'event')->where('created_at', '>=', now()->subMinutes(10))->count();
        if ($recent < Limits::sweep()) {
            return null;
        }
        $key = 'clubarr:workflow-event-sweep:'.$workflow->id;
        $sweep = Cache::get($key);
        if ($sweep === null) {
            $sweep = (string) Str::uuid();
            Cache::put($key, $sweep, now()->addMinutes(10));
            Audit::log('workflow.sweep_held', $workflow, ['workflow' => $workflow->name, 'members' => $recent + 1, 'limit' => Limits::sweep(), 'sweep' => $sweep]);
        }

        return $sweep;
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
