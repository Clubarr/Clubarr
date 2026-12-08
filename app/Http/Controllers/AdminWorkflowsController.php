<?php

namespace App\Http\Controllers;

use App\Automation\Capabilities;
use App\Automation\Graph;
use App\Automation\Nodes\Triggers\EventTrigger;
use App\Automation\Registry;
use App\Automation\Runs;
use App\Automation\Templates;
use App\Automation\Upcoming;
use App\Automation\Workflows;
use App\Jobs\RunWorkflow;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Models\WorkflowRunStep;
use App\Models\WorkflowVersion;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Automation: the dashboard, the workflow builder, and what admins do with runs. */
final class AdminWorkflowsController
{
    public const STATUSES = [WorkflowRun::QUEUED, WorkflowRun::RUNNING, WorkflowRun::WAITING, WorkflowRun::AWAITING_APPROVAL, WorkflowRun::SUCCEEDED, WorkflowRun::FAILED, WorkflowRun::CANCELLED];

    public function __construct(private Registry $registry, private Workflows $workflows) {}

    public function index(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : null;
        $workflowId = $request->integer('workflow') ?: null;
        $search = mb_substr(trim($request->string('q')->value()), 0, 80);
        $since = now()->subDays(7);

        $runs = WorkflowRun::query()->with('workflow:id,name', 'subject')->where('dry_run', false)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($workflowId, fn ($q) => $q->where('workflow_id', $workflowId))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereHas('workflow', fn ($f) => $f->whereLike('name', '%'.$search.'%'))
                ->orWhere(fn ($m) => $m->where('subject_type', (new User)->getMorphClass())->whereIn('subject_id', User::query()->whereLike('name', '%'.$search.'%')->select('id')))))
            ->latest('id')->paginate(25)->withQueryString();
        $week = WorkflowRun::query()->where('dry_run', false)->where('created_at', '>=', $since)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $finished = (int) ($week[WorkflowRun::SUCCEEDED] ?? 0) + (int) ($week[WorkflowRun::FAILED] ?? 0);

        $open = WorkflowRun::query()->where('dry_run', false)->whereIn('status', WorkflowRun::OPEN)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $openCounts = [
            'queued' => (int) ($open[WorkflowRun::QUEUED] ?? 0),
            'running' => (int) ($open[WorkflowRun::RUNNING] ?? 0),
            'waiting' => (int) ($open[WorkflowRun::WAITING] ?? 0),
            'awaiting_approval' => (int) ($open[WorkflowRun::AWAITING_APPROVAL] ?? 0),
        ];

        $layout = StudioLayout::for($admin, 'workflows');
        $layout['urls'] += $this->urls();

        return Inertia::render('AdminAutomation', $layout + [
            'filters' => ['status' => $status, 'workflow' => $workflowId, 'q' => $search],
            'stats' => [
                'active' => Workflow::query()->where('enabled', true)->count(),
                'inactive' => Workflow::query()->where('enabled', false)->count(),
                'runs' => array_sum($week->all()),
                'succeeded' => (int) ($week[WorkflowRun::SUCCEEDED] ?? 0),
                'failed' => (int) ($week[WorkflowRun::FAILED] ?? 0),
                'successRate' => $finished === 0 ? null : (int) round(100 * (int) ($week[WorkflowRun::SUCCEEDED] ?? 0) / $finished),
                'approvals' => $openCounts['awaiting_approval'],
                'waiting' => $openCounts['waiting'] + $openCounts['queued'] + $openCounts['running'],
                'open' => $openCounts,
            ],
            'workflows' => Workflow::query()->withCount(['runs as failed_count' => fn ($q) => $q->where('dry_run', false)->where('status', WorkflowRun::FAILED)->where('created_at', '>=', $since)])
                ->withMax(['runs as last_run_at' => fn ($q) => $q->where('dry_run', false)], 'created_at')->orderByDesc('enabled')->orderBy('name')->get()
                ->map(fn (Workflow $w) => ['id' => $w->id, 'name' => $w->name, 'description' => $w->description, 'enabled' => $w->enabled,
                    'trigger' => $this->triggerLabel($w), 'failed' => (int) $w->getAttribute('failed_count'),
                    'lastRunAt' => $w->getAttribute('last_run_at') ? Carbon::parse($w->getAttribute('last_run_at'))->toIso8601String() : null,
                    'url' => route('filament.admin.studio.workflows.edit', $w)]),
            'runs' => $runs->through(fn (WorkflowRun $run) => $this->runRow($run)),
            'upcoming' => app(Upcoming::class)->list(),
            'integrations' => MediaServer::query()->orderBy('name')->get(['id', 'name', 'type', 'is_enabled', 'last_error', 'last_checked_at', 'url', 'api_key', 'settings'])
                ->map(fn (MediaServer $s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value, 'status' => ! $s->is_enabled ? 'off' : ($s->last_error === null ? 'ok' : 'fail'),
                    'checkedAt' => $s->last_checked_at?->toIso8601String(), 'capabilities' => array_map(fn ($c) => Capabilities::LABELS[$c] ?? $c, Capabilities::for($s))]),
            'templates' => collect(Templates::previews($this->registry))->map(fn (array $t, string $key) => [
                'key' => $key,
                'allowed' => $this->missing($admin, Graph::from(Templates::get($key)['graph'] ?? [])->permissions($this->registry)) === [],
            ] + $t)->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'template' => ['nullable', 'string', 'max:60']]);
        $template = filled($data['template'] ?? null) ? Templates::get($data['template']) : null;
        if (filled($data['template'] ?? null) && $template === null) {
            throw ValidationException::withMessages(['template' => __('That template is not known.')]);
        }
        $this->mayUse($request->user(), Graph::from($template['graph'] ?? []));
        $workflow = $this->workflows->create($data['name'], $template['graph'] ?? ['nodes' => [], 'edges' => []], $request->user(),
            $template === null ? null : __($template['description']), $template === null ? null : $data['template']);

        return redirect()->route('filament.admin.studio.workflows.edit', $workflow);
    }

    public function edit(Request $request, Workflow $workflow): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $version = $workflow->activeVersion;
        $layout = StudioLayout::for($admin, 'workflows');
        $layout['urls'] += $this->urls() + [
            'save' => route('filament.admin.studio.workflows.update', $workflow),
            'validate' => route('filament.admin.studio.workflows.validate', $workflow),
            'enable' => route('filament.admin.studio.workflows.enable', $workflow),
            'disable' => route('filament.admin.studio.workflows.disable', $workflow),
            'run' => route('filament.admin.studio.workflows.run', $workflow),
            'export' => route('filament.admin.studio.workflows.export', $workflow),
            'destroy' => route('filament.admin.studio.workflows.destroy', $workflow),
            'members' => route('filament.admin.studio.workflows.members'),
        ];
        $graph = Graph::from($version->graph ?? []);
        $authors = User::query()->whereIn('id', $workflow->versions()->whereNotNull('created_by')->distinct()->pluck('created_by'))->pluck('name', 'id');

        return Inertia::render('AdminWorkflowBuilder', $layout + [
            'workflow' => ['id' => $workflow->id, 'name' => $workflow->name, 'description' => $workflow->description, 'enabled' => $workflow->enabled,
                'version' => $version?->number, 'graph' => $graph->toArray(), 'errors' => $graph->errors($this->registry)],
            'versions' => ($versions = $workflow->versions()->latest('number')->limit(30)->get(['id', 'number', 'note', 'created_by', 'created_at']))
                ->map(fn (WorkflowVersion $v) => ['id' => $v->id, 'number' => $v->number, 'note' => $v->note, 'at' => $v->created_at?->toIso8601String(),
                    'by' => $authors[$v->created_by] ?? null, 'active' => $v->id === $workflow->active_version_id,
                    'restore' => route('filament.admin.studio.workflows.restore', [$workflow, $v])]),
            'catalogue' => array_map(fn (array $node) => $node + ['allowed' => $this->missing($admin, $this->registry->get($node['type'])->permissions()) === []], $this->registry->catalogue()),
            'options' => $this->options(),
            'recent' => $workflow->runs()->with('workflow:id,name', 'subject')->latest('id')->limit(10)->get()->map(fn (WorkflowRun $run) => $this->runRow($run)),
        ]);
    }

    public function update(Request $request, Workflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:500'],
            'graph' => ['required', 'array'], 'graph.nodes' => ['present', 'array', 'max:'.Graph::MAX_NODES], 'graph.edges' => ['present', 'array', 'max:200'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $this->mayUse($request->user(), Graph::from($data['graph']));
        DB::transaction(function () use ($workflow, $data, $request) {
            $workflow->fill(['name' => $data['name'], 'description' => $data['description'] ?? null])->save();
            $this->workflows->save($workflow, $data['graph'], $request->user(), $data['note'] ?? null);
        });

        return back()->with('success', __('Saved as a new version.'));
    }

    /** Problems with a graph as it is being built, without saving it. */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['graph' => ['required', 'array'], 'graph.nodes' => ['present', 'array', 'max:'.Graph::MAX_NODES], 'graph.edges' => ['present', 'array', 'max:200']]);

        return response()->json(['errors' => Graph::from($data['graph'])->errors($this->registry)]);
    }

    public function enable(Request $request, Workflow $workflow): RedirectResponse
    {
        $this->mayUse($request->user(), Graph::from($workflow->activeVersion->graph ?? []));
        $this->workflows->enable($workflow);

        return back()->with('success', __('The workflow is on.'));
    }

    public function disable(Workflow $workflow): RedirectResponse
    {
        $this->workflows->disable($workflow);

        return back()->with('success', __('The workflow is off. Runs under way were stopped.'));
    }

    public function restore(Request $request, Workflow $workflow, WorkflowVersion $version): RedirectResponse
    {
        abort_unless($version->workflow_id === $workflow->id, 404);
        $this->mayUse($request->user(), Graph::from($version->graph));
        $this->workflows->restore($workflow, $version, $request->user());

        return back()->with('success', __('Version :number restored as a new version.', ['number' => $version->number]));
    }

    /** Runs it now: a dry-run any time the graph is valid, a real run only while the workflow is on. */
    public function run(Request $request, Workflow $workflow, Runs $runs): RedirectResponse
    {
        $data = $request->validate(['member' => ['nullable', 'integer'], 'dry' => ['required', 'boolean']]);
        $graph = Graph::from($workflow->activeVersion->graph ?? []);
        $this->workflows->assertValid($graph);
        if (! $data['dry']) {
            $this->mayUse($request->user(), $graph);
        }
        if (! $data['dry'] && ! $workflow->enabled) {
            throw ValidationException::withMessages(['run' => __('Turn the workflow on to run it for real, or make a dry-run.')]);
        }
        $member = isset($data['member']) ? User::query()->where('is_admin', false)->find($data['member']) : null;
        if (isset($data['member']) && $member === null) {
            throw ValidationException::withMessages(['member' => __('Choose a member.')]);
        }
        $run = $runs->start($workflow, 'manual', $member, 'manual:'.Str::uuid(), [], 0, null, (bool) $data['dry'], $request->user()?->id);
        Audit::log($data['dry'] ? 'workflow.dry_run' : 'workflow.run_by_hand', $workflow, ['run' => $run?->id, 'member' => $member?->id]);

        return redirect()->route('filament.admin.studio.workflows.runs.show', $run);
    }

    public function export(Workflow $workflow): StreamedResponse
    {
        $body = json_encode(['format' => 'clubarr-workflow', 'version' => 1, 'name' => $workflow->name, 'description' => $workflow->description,
            'graph' => Graph::from($workflow->activeVersion->graph ?? [])->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        Audit::log('workflow.exported', $workflow, ['name' => $workflow->name]);

        return response()->streamDownload(fn () => print ($body), Str::slug($workflow->name ?: 'workflow').'.workflow.json', ['Content-Type' => 'application/json']);
    }

    /** A workflow from an exported file, made switched off. Servers, groups and templates that are not here are left to choose. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:200', 'mimetypes:application/json,text/plain']]);
        $data = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);
        if (! is_array($data) || ($data['format'] ?? null) !== 'clubarr-workflow' || ! is_array($data['graph'] ?? null)) {
            throw ValidationException::withMessages(['file' => __('This is not a Clubarr workflow file.')]);
        }
        $graph = $this->forget(Graph::from($data['graph'])->toArray());
        $this->mayUse($request->user(), Graph::from($graph));
        $workflow = $this->workflows->create(mb_substr(is_string($data['name'] ?? null) ? $data['name'] : __('Imported workflow'), 0, 120), $graph, $request->user(),
            is_string($data['description'] ?? null) ? mb_substr($data['description'], 0, 500) : null);
        Audit::log('workflow.imported', $workflow, ['name' => $workflow->name]);

        return redirect()->route('filament.admin.studio.workflows.edit', $workflow)->with('success', __('Imported. Check every step, then turn it on.'));
    }

    public function destroy(Workflow $workflow): RedirectResponse
    {
        $name = $workflow->name;
        $this->workflows->disable($workflow);
        $workflow->delete();
        Audit::log('workflow.deleted', null, ['name' => $name]);

        return redirect()->route('filament.admin.studio.workflows')->with('success', __('Workflow deleted.'));
    }

    /** Members to pick for a test run, by name or email. */
    public function members(Request $request): JsonResponse
    {
        $q = mb_substr(trim($request->string('q')->value()), 0, 60);
        if (mb_strlen($q) < 2) {
            return response()->json(['members' => []]);
        }

        // Emails only for staff who may see members; others pick by name.
        $emails = AdminRole::can($request->user(), Permission::MEMBERS_VIEW);

        return response()->json(['members' => User::query()->where('is_admin', false)
            ->where(fn ($w) => $emails ? $w->whereLike('name', '%'.$q.'%')->orWhereLike('email', '%'.$q.'%') : $w->whereLike('name', '%'.$q.'%'))
            ->orderBy('name')->limit(10)->get(['id', 'name', 'email'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $emails ? $u->email : null])]);
    }

    public function showRun(Request $request, WorkflowRun $run): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $run->load('workflow', 'version', 'steps');
        $graph = Graph::from($run->version->graph);
        $layout = StudioLayout::for($admin, 'workflows');
        $layout['urls'] += $this->urls() + [
            'retry' => route('filament.admin.studio.workflows.runs.retry', $run),
            'approve' => route('filament.admin.studio.workflows.runs.approve', $run),
            'cancel' => route('filament.admin.studio.workflows.runs.cancel', $run),
            'workflow' => route('filament.admin.studio.workflows.edit', $run->workflow),
        ];

        return Inertia::render('AdminWorkflowRun', $layout + [
            'run' => $this->runRow($run) + [
                'version' => $run->version->number, 'context' => $this->safeContext($run), 'error' => $run->error,
                'startedAt' => $run->started_at?->toIso8601String(), 'observedAt' => now()->toIso8601String(),
                'workflowEnabled' => $run->workflow->enabled, 'canManage' => $this->missing($admin, $graph->permissions($this->registry)) === [],
                'canRetryRun' => ! $run->dry_run && $run->workflow->enabled && in_array($run->status, [WorkflowRun::FAILED, WorkflowRun::CANCELLED], true)
                    && (! isset($run->context['sweep']) || $run->approved_at !== null),
                'approvedAt' => $run->approved_at?->toIso8601String(), 'approvedBy' => $run->approved_by === null ? null : User::query()->whereKey($run->approved_by)->value('name'),
                'sweep' => $run->context['sweep'] ?? null,
                'sweepSize' => isset($run->context['sweep']) ? WorkflowRun::query()->where('workflow_id', $run->workflow_id)->where('status', WorkflowRun::AWAITING_APPROVAL)->where('context->sweep', $run->context['sweep'])->count() : 0,
            ],
            'steps' => collect($graph->nodes)->map(function (array $node) use ($run) {
                $step = $run->steps->firstWhere('node_id', $node['id']);
                $type = $this->registry->has($node['type']) ? $this->registry->get($node['type']) : null;

                return ['id' => $node['id'], 'type' => $node['type'], 'kind' => $type?->kind(), 'label' => $type?->label() ?? $node['type'], 'destructive' => $type?->destructive() ?? false,
                    'status' => $step->status ?? 'not_reached', 'attempt' => $step->attempt ?? 0, 'summary' => $step->output['summary'] ?? null, 'error' => $step?->error,
                    'branch' => $step->output['branch'] ?? null, 'startedAt' => $step?->started_at?->toIso8601String(), 'finishedAt' => $step?->finished_at?->toIso8601String(),
                    'nextAttemptAt' => $step?->next_attempt_at?->toIso8601String()];
            })->sortBy(fn (array $s) => $s['startedAt'] ?? '9999')->values(),
        ]);
    }

    /** A failed or cancelled run tries again from the step that failed; steps that succeeded are not repeated. */
    public function retry(Request $request, WorkflowRun $run): RedirectResponse
    {
        abort_if($run->dry_run, 404);
        $this->mayUse($request->user(), Graph::from($run->version->graph));
        if (! in_array($run->status, [WorkflowRun::FAILED, WorkflowRun::CANCELLED], true)) {
            throw ValidationException::withMessages(['run' => __('Only a failed or stopped run can be tried again.')]);
        }
        if (! $run->workflow->enabled) {
            throw ValidationException::withMessages(['run' => __('Turn the workflow on first.')]);
        }
        // A run held in a sweep and then stopped was never approved: trying it again must not skip approval.
        if (isset($run->context['sweep']) && $run->approved_at === null) {
            throw ValidationException::withMessages(['run' => __('This run was held for approval and never approved. Start the workflow again instead.')]);
        }
        DB::transaction(function () use ($run): void {
            if (WorkflowRun::query()->whereKey($run->id)->where('status', $run->status)
                ->update(['status' => WorkflowRun::QUEUED, 'error' => null, 'finished_at' => null, 'resume_at' => null]) !== 1) {
                throw ValidationException::withMessages(['run' => __('Only a failed or stopped run can be tried again.')]);
            }
            $run->steps()->whereIn('status', [WorkflowRunStep::FAILED, WorkflowRunStep::RETRYING, 'running'])->update(['status' => WorkflowRunStep::RETRYING, 'attempt' => 0, 'next_attempt_at' => null, 'error' => null]);
        });
        Audit::log('workflow.run_retried', $run->workflow, ['run' => $run->id]);
        RunWorkflow::dispatch($run->id)->afterCommit();

        return back()->with('success', __('Trying again.'));
    }

    /** Approves a run waiting for approval; with "all", every run of the same held sweep. */
    public function approve(Request $request, WorkflowRun $run): RedirectResponse
    {
        $this->mayUse($request->user(), Graph::from($run->version->graph));
        if ($run->status !== WorkflowRun::AWAITING_APPROVAL) {
            throw ValidationException::withMessages(['run' => __('This run is not waiting for approval.')]);
        }
        if (! $run->workflow->enabled) {
            throw ValidationException::withMessages(['run' => __('Turn the workflow on first.')]);
        }
        $sweep = $request->boolean('all') ? ($run->context['sweep'] ?? null) : null;
        $ids = $sweep === null ? [$run->id] : WorkflowRun::query()->where('workflow_id', $run->workflow_id)->where('status', WorkflowRun::AWAITING_APPROVAL)
            ->where('context->sweep', $sweep)->pluck('id')->all();
        WorkflowRun::query()->whereKey($ids)->where('status', WorkflowRun::AWAITING_APPROVAL)
            ->update(['status' => WorkflowRun::QUEUED, 'approved_by' => $request->user()?->id, 'approved_at' => now()]);
        Audit::log('workflow.run_approved', $run->workflow, ['runs' => count($ids), 'sweep' => $sweep]);
        foreach ($ids as $id) {
            RunWorkflow::dispatch($id)->afterCommit();
        }

        return back()->with('success', trans_choice('Approved. :count run goes on.|Approved. :count runs go on.', count($ids)));
    }

    public function cancel(Request $request, WorkflowRun $run): RedirectResponse
    {
        if (! $run->isOpen()) {
            throw ValidationException::withMessages(['run' => __('This run has already ended.')]);
        }
        $sweep = $request->boolean('all') ? ($run->context['sweep'] ?? null) : null;
        WorkflowRun::query()->whereIn('status', WorkflowRun::OPEN)
            ->when($sweep, fn ($q) => $q->where('workflow_id', $run->workflow_id)->where('context->sweep', $sweep), fn ($q) => $q->whereKey($run->id))
            ->update(['status' => WorkflowRun::CANCELLED, 'error' => __('Stopped by :name.', ['name' => $request->user()?->name]), 'finished_at' => now(), 'resume_at' => null]);
        Audit::log('workflow.run_cancelled', $run->workflow, ['run' => $run->id, 'sweep' => $sweep]);

        return back()->with('success', __('Stopped.'));
    }

    /**
     * A workflow never does more than the admin who saves, enables, runs or
     * approves it may do by hand.
     */
    private function mayUse(?User $admin, Graph $graph): void
    {
        $missing = $admin === null ? ['?'] : $this->missing($admin, $graph->permissions($this->registry));
        if ($missing !== []) {
            $labels = array_merge(...array_values(Permission::groups()));
            throw ValidationException::withMessages(['graph' => __('Your role may not use some of these steps. They need: :permissions.',
                ['permissions' => implode(', ', array_map(fn (string $p) => $labels[$p] ?? $p, $missing))])]);
        }
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function missing(User $admin, array $permissions): array
    {
        return array_values(array_filter($permissions, fn (string $p) => ! AdminRole::can($admin, $p)));
    }

    /** @return array<string, string> */
    private function urls(): array
    {
        return [
            'workflows' => route('filament.admin.studio.workflows'),
            'create' => route('filament.admin.studio.workflows.store'),
            'import' => route('filament.admin.studio.workflows.import'),
        ];
    }

    /** @return array<string, mixed> */
    private function runRow(WorkflowRun $run): array
    {
        $subject = $run->subject_type === null ? null : $run->subject;

        return ['id' => $run->id, 'workflow' => $run->workflow->name ?? '?', 'workflowId' => $run->workflow_id, 'status' => $run->status, 'trigger' => $run->trigger,
            'dry' => $run->dry_run, 'depth' => $run->depth, 'subject' => $subject === null ? null : (string) ($subject->getAttribute('name') ?? class_basename($subject).' #'.$subject->getKey()),
            'createdAt' => $run->created_at->toIso8601String(), 'finishedAt' => $run->finished_at?->toIso8601String(), 'resumeAt' => $run->resume_at?->toIso8601String(),
            'error' => $run->error === null ? null : mb_substr($run->error, 0, 200), 'url' => route('filament.admin.studio.workflows.runs.show', $run)];
    }

    /** The event that started a run, without anything that could be personal beyond what the audit log shows. */
    private function safeContext(WorkflowRun $run): array
    {
        $event = $run->context['event'] ?? null;

        return ['event' => $event === null ? null : ['action' => $event['action'] ?? null, 'label' => EventTrigger::EVENTS[$event['action'] ?? '']['0'] ?? null,
            'meta' => array_filter((array) ($event['meta'] ?? []), fn ($v) => is_scalar($v))]];
    }

    private function triggerLabel(Workflow $workflow): string
    {
        return match ($workflow->trigger_type) {
            'event' => EventTrigger::EVENTS[$workflow->trigger_key ?? '']['0'] ?? (string) $workflow->trigger_key,
            'schedule' => 'On a schedule', 'window' => 'Around a membership\'s end', 'manual' => 'When an admin runs it',
            default => 'No trigger yet',
        };
    }

    /** @return array<string, mixed> what the builder's fields can choose from (never a secret) */
    private function options(): array
    {
        return [
            'servers' => MediaServer::query()->with('libraries:id,media_server_id,external_id,name')->orderBy('name')->get()
                ->map(fn (MediaServer $s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value, 'enabled' => $s->is_enabled, 'capabilities' => Capabilities::for($s),
                    'libraries' => $s->libraries->map(fn ($l) => ['id' => (string) $l->external_id, 'name' => $l->name])->values()]),
            'groups' => MemberGroup::query()->orderBy('name')->get(['id', 'name'])->map(fn (MemberGroup $g) => ['id' => $g->id, 'name' => $g->name]),
            'templates' => Invitation::query()->where('is_template', true)->orderBy('label')->get(['id', 'label'])->map(fn (Invitation $i) => ['id' => $i->id, 'name' => $i->label ?? '#'.$i->id]),
            'capabilities' => Capabilities::LABELS,
        ];
    }

    /**
     * An imported graph keeps servers, groups and templates only when they exist here.
     *
     * @param  array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}  $graph
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    private function forget(array $graph): array
    {
        foreach ($graph['nodes'] as $i => $node) {
            if (! $this->registry->has($node['type'])) {
                continue;
            }
            foreach ($this->registry->get($node['type'])->fields() as $field) {
                $value = $node['config'][$field['name']] ?? null;
                $exists = match ($field['type']) {
                    'server' => MediaServer::query()->whereKey((int) $value)->exists(),
                    'group' => MemberGroup::query()->whereKey((int) $value)->exists(),
                    'template' => Invitation::query()->where('is_template', true)->whereKey((int) $value)->exists(),
                    default => true,
                };
                if ($value !== null && ! $exists) {
                    unset($graph['nodes'][$i]['config'][$field['name']]);
                }
                if ($field['type'] === 'libraries') {
                    unset($graph['nodes'][$i]['config'][$field['name']]);
                }
            }
        }

        return $graph;
    }
}
