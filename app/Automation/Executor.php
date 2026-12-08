<?php

namespace App\Automation;

use App\Automation\Nodes\Flow\Delay;
use App\Automation\Nodes\Flow\Stop;
use App\Automation\Nodes\Triggers\MembershipWindowTrigger;
use App\MediaServers\MediaServerException;
use App\Models\WorkflowRun;
use App\Models\WorkflowRunStep;
use App\Services\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Walks a run's graph from where it stopped. Every node runs at most once per
 * run and its result is kept, so a run that is picked up again (after a
 * delay, a retry or a restart) never repeats a step that succeeded.
 */
final class Executor
{
    public function __construct(private Registry $registry) {}

    public function advance(WorkflowRun $run): void
    {
        $run->refresh();
        if (! in_array($run->status, [WorkflowRun::QUEUED, WorkflowRun::RUNNING, WorkflowRun::WAITING], true)) {
            return;
        }
        if ($run->status === WorkflowRun::WAITING && $run->resume_at !== null && $run->resume_at->isFuture()) {
            return;
        }
        // A workflow turned off acts no more, even with runs already under way (a dry-run only reads).
        if (! $run->dry_run && ! $run->workflow->enabled) {
            $this->close($run, WorkflowRun::CANCELLED, __('The workflow was turned off.'));

            return;
        }
        $graph = Graph::from($run->version->graph);
        $context = new RunContext($run, $run->subject_type === null ? null : $run->subject);
        if ($run->subject_type !== null && $context->subject === null) {
            $this->fail($run, __('What the run was about no longer exists.'));

            return;
        }
        $cursor = $run->cursor;
        if ($cursor === null) {
            $trigger = $graph->trigger($this->registry);
            if ($trigger === null) {
                $this->fail($run, __('The workflow has no trigger.'));

                return;
            }
            // A membership-window run may have waited (approval, queue): the member must still be in the window.
            $type = $this->registry->get($trigger['type']);
            if (! $run->dry_run && $type instanceof MembershipWindowTrigger && $context->subject !== null
                && ! $type->members($trigger['config'], now())->whereKey($context->subject->getKey())->exists()) {
                $this->close($run, WorkflowRun::CANCELLED, __('The member is no longer in the window (their end date changed).'));

                return;
            }
            $this->step($run, $trigger['id'], $trigger['type'], WorkflowRunStep::SUCCEEDED, ['summary' => __('Started')]);
            $cursor = $graph->next($trigger['id']);
        }
        // Claim only the state we actually inspected; a concurrent stop wins.
        $previousStatus = $run->status;
        $claimed = WorkflowRun::query()->whereKey($run->id)->where('status', $previousStatus)
            ->update(['status' => WorkflowRun::RUNNING, 'started_at' => $run->started_at ?? now(), 'resume_at' => null, 'cursor' => json_encode($cursor, JSON_THROW_ON_ERROR)]);
        $run->refresh();
        // MariaDB may report zero changed rows for an already-running recovered snapshot.
        // The per-run worker lock still serializes execution.
        if ($run->status !== WorkflowRun::RUNNING || ($claimed !== 1 && $previousStatus !== WorkflowRun::RUNNING)) {
            return;
        }

        while ($cursor !== []) {
            // Turned off or stopped while this run was going: do nothing more.
            if (! $this->stillOpen($run)) {
                return;
            }
            $id = $cursor[0];
            $node = $graph->nodes[$id] ?? null;
            if ($node === null || ! $this->registry->has($node['type'])) {
                array_shift($cursor);

                continue;
            }
            $type = $this->registry->get($node['type']);
            $step = WorkflowRunStep::query()->firstOrNew(['workflow_run_id' => $run->id, 'node_id' => $id], ['type' => $node['type'], 'status' => 'new', 'attempt' => 0]);
            if (in_array($step->status, [WorkflowRunStep::SUCCEEDED, WorkflowRunStep::PREVIEW, WorkflowRunStep::SKIPPED], true)) {
                array_shift($cursor);
                $cursor = $this->push($cursor, $graph->next($id, $step->output['branch'] ?? null));

                continue;
            }
            $outcome = match (true) {
                $type instanceof Condition => $this->condition($type, $node, $step, $context),
                $type instanceof Delay => $this->delay($type, $node, $step, $run),
                $type instanceof Stop => $this->finish($step, ['summary' => __('Stopped here')], 'stop'),
                $type instanceof Action => $this->action($type, $node, $step, $context),
                default => $this->finish($step, ['summary' => ''], null),
            };
            if ($outcome === 'stop') {
                $cursor = [];

                break;
            }
            if ($outcome === 'pause' || $outcome === 'failed') {
                $run->forceFill(['cursor' => $cursor])->save();

                return;
            }
            array_shift($cursor);
            $cursor = $this->push($cursor, $graph->next($id, $outcome === 'true' || $outcome === 'false' ? $outcome : null));
            $run->forceFill(['cursor' => $cursor])->save();
        }
        $this->close($run, WorkflowRun::SUCCEEDED, null);
    }

    /** Still running, and its workflow still on (dry-runs only read). Read fresh: an admin may have stopped it meanwhile. */
    private function stillOpen(WorkflowRun $run): bool
    {
        $status = WorkflowRun::query()->whereKey($run->id)->value('status');

        return $status === WorkflowRun::RUNNING && ($run->dry_run || (bool) $run->workflow()->value('enabled'));
    }

    /** Ends the run, unless an admin already ended it (a stop is never overwritten). */
    private function close(WorkflowRun $run, string $status, ?string $error): void
    {
        WorkflowRun::query()->whereKey($run->id)->whereIn('status', [WorkflowRun::QUEUED, WorkflowRun::RUNNING, WorkflowRun::WAITING])
            ->update(['status' => $status, 'finished_at' => now(), 'resume_at' => null, 'error' => $error === null ? null : mb_substr($error, 0, 500), 'updated_at' => now()]
                + ($status === WorkflowRun::SUCCEEDED ? ['cursor' => '[]'] : []));
        $run->refresh();
    }

    /**
     * @param  array{id: string, type: string, config: array<string, mixed>}  $node
     */
    private function condition(Condition $type, array $node, WorkflowRunStep $step, RunContext $context): string
    {
        try {
            $answer = $type->test($context, $node['config']) ? 'true' : 'false';
        } catch (Throwable $e) {
            // Never guess a branch: a "no" could lead to taking access away.
            return $this->failed($type, $node['config'], $step, $context->run, $e, $step->attempt + 1);
        }
        $this->finish($step, ['summary' => $answer === 'true' ? __('Yes') : __('No'), 'branch' => $answer], null);

        return $answer;
    }

    /**
     * @param  array{id: string, type: string, config: array<string, mixed>}  $node
     */
    private function delay(Delay $type, array $node, WorkflowRunStep $step, WorkflowRun $run): string
    {
        if ($run->dry_run) {
            return $this->finish($step, ['summary' => __('Would wait :seconds seconds', ['seconds' => $type->seconds($node['config'])])], null, WorkflowRunStep::PREVIEW);
        }
        if ($step->status === WorkflowRunStep::WAITING && $step->next_attempt_at !== null && $step->next_attempt_at->lte(now())) {
            return $this->finish($step, ['summary' => __('Waited')], null);
        }
        if ($step->status !== WorkflowRunStep::WAITING) {
            $step->forceFill(['status' => WorkflowRunStep::WAITING, 'started_at' => now(), 'next_attempt_at' => now()->addSeconds($type->seconds($node['config']))])->save();
        }
        $this->pause($run, WorkflowRun::WAITING, $step->next_attempt_at);

        return 'pause';
    }

    /**
     * @param  array{id: string, type: string, config: array<string, mixed>}  $node
     */
    private function action(Action $type, array $node, WorkflowRunStep $step, RunContext $context): string
    {
        $run = $context->run;
        $config = $node['config'];
        if ($run->dry_run) {
            try {
                $summary = $type->preview($context, $config);
            } catch (ActionFailed $e) {
                $summary = __('Would fail: :reason', ['reason' => $e->getMessage()]);
            }

            return $this->finish($step, ['summary' => $summary], null, WorkflowRunStep::PREVIEW);
        }
        if ($step->status === WorkflowRunStep::RETRYING && $step->next_attempt_at !== null && $step->next_attempt_at->isFuture()) {
            $this->pause($run, WorkflowRun::WAITING, $step->next_attempt_at);

            return 'pause';
        }
        if ($type->destructive() && ($config['require_approval'] ?? false) && $run->approved_at === null) {
            $step->forceFill(['status' => WorkflowRunStep::WAITING, 'started_at' => $step->started_at ?? now(), 'output' => ['summary' => __('Waiting for approval')]])->save();
            if ($this->pause($run, WorkflowRun::AWAITING_APPROVAL)) {
                EventBus::within($run, fn () => Audit::log('workflow.awaiting_approval', $run->workflow, ['run' => $run->id, 'step' => $type->label()]));
            }

            return 'pause';
        }
        $attempt = $step->attempt + 1;
        $step->forceFill(['status' => 'running', 'attempt' => $attempt, 'started_at' => now(), 'error' => null])->save();
        try {
            $result = $this->exclusively($context, fn () => EventBus::within($run, fn () => $type->run($context, $config)));

            return $this->finish($step, $result, null);
        } catch (Throwable $e) {
            return $this->failed($type, $config, $step, $run, $e, $attempt);
        }
    }

    /**
     * A step that threw: tried again later while that can help, else the run fails.
     *
     * @param  array<string, mixed>  $config
     */
    private function failed(Node $type, array $config, WorkflowRunStep $step, WorkflowRun $run, Throwable $e, int $attempt): string
    {
        [$message, $retry] = $this->explain($e);
        $limit = max(1, min(10, (int) ($config['attempts'] ?? Limits::ATTEMPTS)));
        if ($retry && $attempt < $limit) {
            $at = now()->addSeconds(Limits::backoff($attempt));
            $step->forceFill(['status' => WorkflowRunStep::RETRYING, 'attempt' => $attempt, 'error' => $message, 'next_attempt_at' => $at])->save();
            $this->pause($run, WorkflowRun::WAITING, $at);

            return 'pause';
        }
        $step->forceFill(['status' => WorkflowRunStep::FAILED, 'error' => $message, 'finished_at' => now(), 'next_attempt_at' => null])->save();
        if ($type instanceof Action && ($config['continue_on_error'] ?? false)) {
            return 'next';
        }
        $this->fail($run, __(':step failed: :reason', ['step' => __($type->label()), 'reason' => $message]));

        return 'failed';
    }

    /** A late worker must not replace an administrator's terminal state. */
    private function pause(WorkflowRun $run, string $status, ?Carbon $resumeAt = null): bool
    {
        $changed = WorkflowRun::query()->whereKey($run->id)->where('status', WorkflowRun::RUNNING)
            ->update(['status' => $status, 'resume_at' => $resumeAt]) === 1;
        $run->refresh();

        return $changed;
    }

    /**
     * One run at a time acts on the same member or server.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function exclusively(RunContext $context, callable $work): mixed
    {
        // Requests and accounts refer to the same member as member-triggered runs.
        $subject = $context->member() ?? $context->subject;
        if ($subject === null) {
            return $work();
        }
        $lock = Cache::lock('clubarr:workflow-subject:'.$subject->getMorphClass().':'.$subject->getKey(), 330);
        if (! $lock->get()) {
            throw new ActionFailed(__('Another workflow is acting on the same member right now.'));
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** @return array{0: string, 1: bool} a safe message for admins, and whether trying again can help */
    private function explain(Throwable $e): array
    {
        if ($e instanceof ActionFailed) {
            return [mb_substr($e->getMessage(), 0, 300), $e->retry];
        }
        if ($e instanceof MediaServerException) {
            return [mb_substr($e->getMessage(), 0, 300), true];
        }
        report($e);

        return [__('Unexpected error (:type). Details are in the log.', ['type' => class_basename($e)]), true];
    }

    /** @param array<string, mixed> $output */
    private function finish(WorkflowRunStep $step, array $output, ?string $outcome, string $status = WorkflowRunStep::SUCCEEDED): string
    {
        $step->forceFill(['status' => $status, 'output' => $output, 'started_at' => $step->started_at ?? now(), 'finished_at' => now(), 'next_attempt_at' => null])->save();

        return $outcome ?? 'next';
    }

    /** @param array<string, mixed> $output */
    private function step(WorkflowRun $run, string $id, string $type, string $status, array $output): void
    {
        WorkflowRunStep::query()->updateOrCreate(['workflow_run_id' => $run->id, 'node_id' => $id],
            ['type' => $type, 'status' => $status, 'output' => $output, 'started_at' => now(), 'finished_at' => now()]);
    }

    public function fail(WorkflowRun $run, string $message): void
    {
        $this->close($run, WorkflowRun::FAILED, $message);
        if ($run->status === WorkflowRun::FAILED && ! $run->dry_run) {
            // Inside the run: a workflow started by "a workflow failed" is one level deeper and never this one.
            EventBus::within($run, fn () => Audit::log('workflow.failed', $run->workflow, ['run' => $run->id, 'workflow' => $run->workflow->name]));
        }
    }

    /**
     * @param  list<string>  $cursor
     * @param  list<string>  $add
     * @return list<string>
     */
    private function push(array $cursor, array $add): array
    {
        foreach ($add as $id) {
            if (! in_array($id, $cursor, true)) {
                $cursor[] = $id;
            }
        }

        return $cursor;
    }
}
