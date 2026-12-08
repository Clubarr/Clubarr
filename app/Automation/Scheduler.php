<?php

namespace App\Automation;

use App\Automation\Nodes\Triggers\MembershipWindowTrigger;
use App\Automation\Nodes\Triggers\ScheduleTrigger;
use App\Jobs\RunWorkflow;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Called every minute (clubarr:workflows): starts scheduled and membership
 * window runs that are due, picks up runs whose wait or retry is over, and
 * runs a worker lost (a container restart) so nothing open is forgotten.
 */
final class Scheduler
{
    /** A run that has not moved for this long while running or queued is handed to a worker again. */
    public const STALE_MINUTES = 10;

    public function __construct(private Registry $registry, private Runs $runs) {}

    /** @return array{started: int, held: int, resumed: int, recovered: int} */
    public function tick(Carbon $now): array
    {
        $counts = ['started' => 0, 'held' => 0, 'resumed' => 0, 'recovered' => 0];
        $workflows = Workflow::query()->where('enabled', true)->whereIn('trigger_type', ['schedule', 'window'])->with('activeVersion')->get();
        foreach ($workflows as $workflow) {
            if ($workflow->activeVersion === null) {
                continue;
            }
            $graph = Graph::from($workflow->activeVersion->graph);
            $trigger = $graph->trigger($this->registry);
            $type = $trigger === null ? null : $this->registry->get($trigger['type']);
            if ($type instanceof ScheduleTrigger && ($slot = $type->slot($trigger['config'], $now)) !== null) {
                $counts['started'] += $this->runs->start($workflow, 'schedule', null, 'slot:'.$slot) !== null ? 1 : 0;
            }
            if ($type instanceof MembershipWindowTrigger) {
                [$started, $held] = $this->window($workflow, $graph, $type, $trigger['config'], $now);
                $counts['started'] += $started;
                $counts['held'] += $held;
            }
        }

        // Queued once: a run handed on is QUEUED (the recovery below picks it up if that job is lost), not dispatched every minute.
        foreach (WorkflowRun::query()->where('status', WorkflowRun::WAITING)->where('resume_at', '<=', $now)->pluck('id') as $id) {
            if (WorkflowRun::query()->whereKey($id)->where('status', WorkflowRun::WAITING)->where('resume_at', '<=', $now)->update(['status' => WorkflowRun::QUEUED, 'updated_at' => $now]) === 1) {
                RunWorkflow::dispatch($id);
                $counts['resumed']++;
            }
        }
        $stale = WorkflowRun::query()->whereIn('status', [WorkflowRun::RUNNING, WorkflowRun::QUEUED])->where('updated_at', '<', $now->copy()->subMinutes(self::STALE_MINUTES))->get();
        foreach ($stale as $run) {
            if (WorkflowRun::query()->whereKey($run->id)->whereIn('status', [WorkflowRun::RUNNING, WorkflowRun::QUEUED])
                ->where('updated_at', '<', $now->copy()->subMinutes(self::STALE_MINUTES))->update(['updated_at' => $now]) === 1) {
                RunWorkflow::dispatch($run->id);
                $counts['recovered']++;
            }
        }

        return $counts;
    }

    /**
     * One run per member in the window and end date. When the workflow takes
     * access away and more members than the sweep limit are new in the
     * window at once, they all wait for an admin's approval.
     *
     * @param  array<string, mixed>  $config
     * @return array{0: int, 1: int}
     */
    private function window(Workflow $workflow, Graph $graph, MembershipWindowTrigger $type, array $config, Carbon $now): array
    {
        $members = $type->members($config, $now)->limit(5000)->get(['id', 'access_expires_at']);
        $keys = $members->mapWithKeys(fn ($m) => [$m->id => 'member:'.$m->id.':'.$m->access_expires_at?->format('Y-m-d')]);
        $done = WorkflowRun::query()->where('workflow_id', $workflow->id)
            ->whereIn('idempotency_key', $keys->map(fn ($k) => 'wf:'.$workflow->id.':'.$k)->values())->pluck('idempotency_key')->flip();
        $new = $members->filter(fn ($m) => ! isset($done['wf:'.$workflow->id.':'.$keys[$m->id]]));
        if ($new->isEmpty()) {
            return [0, 0];
        }
        $hold = $this->destructive($graph) && $new->count() > Limits::sweep();
        $sweep = $hold ? (string) Str::uuid() : null;
        $made = 0;
        foreach ($new as $member) {
            $made += $this->runs->start($workflow, 'window', $member, $keys[$member->id], $sweep === null ? [] : ['sweep' => $sweep], 0, null, false, null,
                $hold ? WorkflowRun::AWAITING_APPROVAL : WorkflowRun::QUEUED) !== null ? 1 : 0;
        }
        if ($hold) {
            Audit::log('workflow.sweep_held', $workflow, ['workflow' => $workflow->name, 'members' => $made, 'limit' => Limits::sweep(), 'sweep' => $sweep]);
        }

        return $hold ? [0, $made] : [$made, 0];
    }

    public function destructive(Graph $graph): bool
    {
        foreach ($graph->nodes as $node) {
            if ($this->registry->has($node['type']) && $this->registry->get($node['type'])->destructive()) {
                return true;
            }
        }

        return false;
    }
}
