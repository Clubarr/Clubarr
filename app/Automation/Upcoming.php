<?php

namespace App\Automation;

use App\Automation\Nodes\Triggers\ScheduleTrigger;
use App\Models\Workflow;
use App\Models\WorkflowRun;

/** What the automation does next: schedule slots of enabled workflows and runs waiting to go on. */
final class Upcoming
{
    public function __construct(private Registry $registry) {}

    /** @return list<array<string, mixed>> next schedule slots and runs waiting to go on */
    public function list(int $limit = 15): array
    {
        $now = now();
        $items = [];
        foreach (Workflow::query()->where('enabled', true)->where('trigger_type', 'schedule')->with('activeVersion')->get() as $workflow) {
            $trigger = Graph::from($workflow->activeVersion->graph ?? [])->trigger($this->registry);
            $type = $trigger === null ? null : $this->registry->get($trigger['type']);
            if ($type instanceof ScheduleTrigger && ($next = $type->next($trigger['config'], $now)) !== null) {
                $items[] = ['kind' => 'schedule', 'workflow' => $workflow->name, 'at' => $next->toIso8601String(), 'url' => route('filament.admin.studio.workflows.edit', $workflow)];
            }
        }
        foreach (WorkflowRun::query()->with('workflow:id,name')->where('dry_run', false)->where('status', WorkflowRun::WAITING)->whereNotNull('resume_at')->orderBy('resume_at')->limit($limit)->get() as $run) {
            $items[] = ['kind' => 'resume', 'workflow' => $run->workflow->name, 'at' => $run->resume_at?->toIso8601String(), 'url' => route('filament.admin.studio.workflows.runs.show', $run)];
        }
        usort($items, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));

        return array_slice($items, 0, $limit);
    }
}
