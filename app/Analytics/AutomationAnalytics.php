<?php

namespace App\Analytics;

use App\Automation\Registry;
use App\Automation\Upcoming;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Models\WorkflowRunStep;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** How the workflows (Phase 5) did, from their runs and steps. Dry-runs are left out. */
final class AutomationAnalytics
{
    public function __construct(private Registry $registry, private Upcoming $upcoming) {}

    /** @return Builder<WorkflowRun> */
    private function runs(Period $period): Builder
    {
        return WorkflowRun::query()->where('dry_run', false)->whereBetween('created_at', [$period->from, $period->to]);
    }

    /** @return array<string, mixed> */
    public function summary(Period $period): array
    {
        $runs = $this->runs($period);
        $statuses = (clone $runs)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $done = (int) ($statuses[WorkflowRun::SUCCEEDED] ?? 0) + (int) ($statuses[WorkflowRun::FAILED] ?? 0);
        $timed = (clone $runs)->whereNotNull('started_at')->whereNotNull('finished_at')->with('workflow:id,name')->limit(20000)->get(['id', 'workflow_id', 'started_at', 'finished_at'])
            ->map(fn (WorkflowRun $r) => ['run' => $r, 'seconds' => max(0, $r->finished_at->getTimestamp() - $r->started_at->getTimestamp())]);
        $steps = WorkflowRunStep::query()->whereIn('workflow_run_id', (clone $runs)->select('id'));
        $names = Workflow::query()->pluck('name', 'id');

        return [
            'period' => $period->toArray(),
            'totals' => [
                'runs' => array_sum($statuses->map(fn ($n) => (int) $n)->all()),
                'succeeded' => (int) ($statuses[WorkflowRun::SUCCEEDED] ?? 0),
                'failed' => (int) ($statuses[WorkflowRun::FAILED] ?? 0),
                'successRate' => $done === 0 ? null : (int) round(100 * (int) ($statuses[WorkflowRun::SUCCEEDED] ?? 0) / $done),
                'failureRate' => $done === 0 ? null : (int) round(100 * (int) ($statuses[WorkflowRun::FAILED] ?? 0) / $done),
                'avgSeconds' => $timed->isEmpty() ? null : round($timed->avg('seconds'), 1),
                'retries' => (int) (clone $steps)->where('attempt', '>', 1)->sum(DB::raw('attempt - 1')),
                'waiting' => WorkflowRun::query()->whereIn('status', [WorkflowRun::WAITING, WorkflowRun::AWAITING_APPROVAL])->count(),
            ],
            'workflows' => (clone $runs)->selectRaw('workflow_id, count(*) as runs, sum(case when status = ? then 1 else 0 end) as failed', [WorkflowRun::FAILED])
                ->groupBy('workflow_id')->orderByDesc('runs')->limit(10)->toBase()->get()
                ->map(fn ($r) => ['id' => (int) $r->workflow_id, 'name' => $names[$r->workflow_id] ?? '?', 'runs' => (int) $r->runs, 'failed' => (int) $r->failed,
                    'url' => route('filament.admin.studio.workflows.edit', (int) $r->workflow_id), 'runsUrl' => route('filament.admin.studio.workflows', ['workflow' => (int) $r->workflow_id])])->all(),
            'failedSteps' => (clone $steps)->where('status', WorkflowRunStep::FAILED)->selectRaw('type, count(*) as n')->groupBy('type')->orderByDesc('n')->limit(8)->toBase()->get()
                ->map(fn ($r) => ['type' => (string) $r->type, 'label' => $this->registry->has((string) $r->type) ? $this->registry->get((string) $r->type)->label() : (string) $r->type, 'failed' => (int) $r->n])->all(),
            'slowest' => $timed->sortByDesc('seconds')->take(8)->values()->map(fn ($t) => ['id' => $t['run']->id, 'workflow' => $t['run']->workflow->name ?? '?', 'seconds' => $t['seconds'],
                'url' => route('filament.admin.studio.workflows.runs.show', $t['run']->id)])->all(),
            'trend' => (clone $runs)->selectRaw(Sql::day('created_at').' as label, count(*) as runs, sum(case when status = ? then 1 else 0 end) as failed', [WorkflowRun::FAILED])
                ->groupBy('label')->orderBy('label')->toBase()->get()->map(fn ($r) => ['label' => (string) $r->label, 'runs' => (int) $r->runs, 'failed' => (int) $r->failed])->all(),
            'upcoming' => $this->upcoming->list(10),
        ];
    }
}
