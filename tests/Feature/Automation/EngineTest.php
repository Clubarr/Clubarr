<?php

namespace Tests\Feature\Automation;

use App\Analytics\ActivityCollector;
use App\Automation\EventBus;
use App\Automation\Executor;
use App\Automation\Limits;
use App\Automation\Runs;
use App\Automation\Scheduler;
use App\Automation\Workflows;
use App\Enums\AccountStatus;
use App\Jobs\RunWorkflow;
use App\Models\AuditLog;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Models\WorkflowRunStep;
use App\Services\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\Automation\BuildsWorkflows;
use Tests\Support\Automation\RecordAction;
use Tests\TestCase;

class EngineTest extends TestCase
{
    use BuildsWorkflows, RefreshDatabase;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerTestNodes();
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
    }

    private function tick(): array
    {
        return app(Scheduler::class)->tick(now());
    }

    private function onEnded(array $steps): Workflow
    {
        return $this->workflow($this->chain('trigger.event', ['event' => 'member.access_ended'], $steps));
    }

    public function test_an_event_starts_a_run_for_its_member_and_every_step_is_recorded(): void
    {
        $workflow = $this->onEnded([['test.record', ['label' => 'first']], ['test.record', ['label' => 'second']]]);

        Audit::log('member.access_ended', $this->anna);

        $run = WorkflowRun::sole();
        $this->assertSame([WorkflowRun::SUCCEEDED, 'event', $workflow->id, $this->anna->id], [$run->status, $run->trigger, $run->workflow_id, $run->subject_id]);
        $this->assertSame([['node' => 'first', 'member' => $this->anna->id], ['node' => 'second', 'member' => $this->anna->id]], RecordAction::$calls);
        $this->assertSame(['t' => 'succeeded', 'n0' => 'succeeded', 'n1' => 'succeeded'], $run->steps()->orderBy('id')->pluck('status', 'node_id')->all());
        $this->assertNotNull($run->event_id);
    }

    public function test_new_verified_native_play_starts_workflow_only_once(): void
    {
        $workflow = $this->workflow($this->chain('trigger.event', ['event' => 'monitoring.play_observed'], [['test.record', ['label' => 'play']]]));
        $server = MediaServer::create(['name' => 'Silo', 'type' => 'silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        $this->anna->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '5', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => true]),
            'silo.local/api/v2/admin/sessions?*' => Http::response(['items' => [
                ['session_id' => 'own', 'user_id' => '5', 'username' => 'anna', 'media_title' => 'Film', 'is_paused' => false],
                ['session_id' => 'unknown', 'user_id' => '6', 'username' => 'anna', 'media_title' => 'Film', 'is_paused' => false],
            ], 'page' => ['has_more' => false]]),
        ]);
        app(ActivityCollector::class)->collect(now());
        $this->travel(30)->seconds();
        app(ActivityCollector::class)->collect(now());

        $run = WorkflowRun::sole();
        $this->assertSame($workflow->id, $run->workflow_id);
        $this->assertSame($this->anna->id, $run->subject_id);
        $this->assertSame(1, AuditLog::where('action', 'monitoring.play_observed')->count());
        $this->assertCount(1, RecordAction::$calls);
    }

    public function test_other_events_and_disabled_workflows_start_nothing(): void
    {
        $this->onEnded([['test.record', ['label' => 'x']]]);
        $this->workflow($this->chain('trigger.event', ['event' => 'member.disabled'], [['test.record', ['label' => 'off']]]), false);

        Audit::log('member.enabled', $this->anna);
        Audit::log('member.disabled', $this->anna);

        $this->assertSame(0, WorkflowRun::count());
    }

    public function test_a_condition_sends_the_run_down_its_yes_or_no_side(): void
    {
        foreach ([true => 'yes', false => 'no'] as $answer => $expected) {
            RecordAction::reset();
            $graph = $this->chain('trigger.manual', [], [['test.answer', ['answer' => (bool) $answer]]]);
            $graph['nodes'][] = ['id' => 'yes', 'type' => 'test.record', 'config' => ['label' => 'yes']];
            $graph['nodes'][] = ['id' => 'no', 'type' => 'test.record', 'config' => ['label' => 'no']];
            $graph['edges'][] = ['id' => 'y', 'source' => 'n0', 'target' => 'yes', 'branch' => 'true'];
            $graph['edges'][] = ['id' => 'f', 'source' => 'n0', 'target' => 'no', 'branch' => 'false'];
            $workflow = $this->workflow($graph);

            app(Runs::class)->start($workflow, 'manual', $this->anna, 'manual:'.$expected);

            $this->assertSame([$expected], array_column(RecordAction::$calls, 'node'));
        }
    }

    public function test_the_same_event_never_runs_a_workflow_twice(): void
    {
        $this->onEnded([['test.record', ['label' => 'once']]]);
        Audit::log('member.access_ended', $this->anna);

        app(EventBus::class)->record(AuditLog::query()->where('action', 'member.access_ended')->sole());

        $this->assertSame(1, WorkflowRun::count());
        $this->assertCount(1, RecordAction::$calls);
    }

    public function test_a_failing_step_is_retried_with_growing_waits_and_then_goes_on(): void
    {
        $this->onEnded([['test.record', ['label' => 'flaky']], ['test.record', ['label' => 'after']]]);
        RecordAction::$failures['flaky'] = 2;

        Audit::log('member.access_ended', $this->anna);
        $run = WorkflowRun::sole();
        $this->assertSame(WorkflowRun::WAITING, $run->status);
        $this->assertEqualsWithDelta(now()->addSeconds(60)->getTimestamp(), $run->resume_at->getTimestamp(), 2);

        $this->travel(30)->seconds();
        $this->tick();
        $this->assertSame(WorkflowRun::WAITING, $run->fresh()->status, 'not yet due');

        $this->travel(31)->seconds();
        $this->tick();
        $run->refresh();
        $this->assertSame(WorkflowRun::WAITING, $run->status);
        $this->assertEqualsWithDelta(now()->addSeconds(120)->getTimestamp(), $run->resume_at->getTimestamp(), 2, 'the wait doubles');

        $this->travel(121)->seconds();
        $this->tick();
        $run->refresh();
        $this->assertSame(WorkflowRun::SUCCEEDED, $run->status);
        $this->assertSame(['flaky', 'after'], array_column(RecordAction::$calls, 'node'));
        $this->assertSame(3, $run->steps()->where('node_id', 'n0')->value('attempt'));
    }

    public function test_a_step_that_cannot_succeed_fails_the_run_at_once_and_is_audited(): void
    {
        $this->onEnded([['test.record', ['label' => 'x', 'fail' => 'permanent']], ['test.record', ['label' => 'never']]]);

        Audit::log('member.access_ended', $this->anna);

        $run = WorkflowRun::sole();
        $this->assertSame(WorkflowRun::FAILED, $run->status);
        $this->assertStringContainsString('Member has no account', (string) $run->error);
        $this->assertSame([], RecordAction::$calls);
        $this->assertDatabaseHas('audit_logs', ['action' => 'workflow.failed', 'subject_id' => $run->workflow_id]);
    }

    public function test_retries_stop_after_the_attempts_allowed(): void
    {
        $this->onEnded([['test.record', ['label' => 'down', 'attempts' => 2]]]);
        RecordAction::$failures['down'] = 5;

        Audit::log('member.access_ended', $this->anna);
        $this->travel(61)->seconds();
        $this->tick();

        $run = WorkflowRun::sole();
        $this->assertSame(WorkflowRun::FAILED, $run->status);
        $this->assertSame(WorkflowRunStep::FAILED, $run->steps()->where('node_id', 'n0')->value('status'));
    }

    public function test_a_wait_is_kept_in_the_database_and_the_run_goes_on_after_it(): void
    {
        $this->onEnded([['flow.delay', ['amount' => 2, 'unit' => 'hours']], ['test.record', ['label' => 'later']]]);

        Audit::log('member.access_ended', $this->anna);
        $this->assertSame(WorkflowRun::WAITING, WorkflowRun::sole()->status);

        $this->travel(119)->minutes();
        $this->tick();
        $this->assertSame([], RecordAction::$calls);

        $this->travel(2)->minutes();
        $this->tick();
        $this->assertSame(WorkflowRun::SUCCEEDED, WorkflowRun::sole()->status);
        $this->assertSame(['later'], array_column(RecordAction::$calls, 'node'));
    }

    public function test_a_dry_run_only_previews_and_changes_nothing(): void
    {
        $workflow = $this->onEnded([['flow.delay', ['amount' => 1, 'unit' => 'days']], ['test.destructive', ['label' => 'remove']]]);

        $run = app(Runs::class)->start($workflow, 'manual', $this->anna, 'dry:1', [], 0, null, true);

        $run->refresh();
        $this->assertSame(WorkflowRun::SUCCEEDED, $run->status);
        $this->assertSame([], RecordAction::$calls);
        $this->assertSame('Would record remove', $run->steps()->where('node_id', 'n1')->value('output')['summary']);
        $this->assertSame(['t' => 'succeeded', 'n0' => 'preview', 'n1' => 'preview'], $run->steps()->orderBy('id')->pluck('status', 'node_id')->all());
    }

    public function test_a_destructive_step_can_wait_for_an_admins_approval(): void
    {
        $this->onEnded([['test.destructive', ['label' => 'remove', 'require_approval' => true]]]);

        Audit::log('member.access_ended', $this->anna);
        $run = WorkflowRun::sole();
        $this->assertSame(WorkflowRun::AWAITING_APPROVAL, $run->status);
        $this->assertSame([], RecordAction::$calls);
        $this->tick();
        $this->assertSame([], RecordAction::$calls, 'the scheduler does not approve');

        $run->forceFill(['approved_at' => now(), 'status' => WorkflowRun::QUEUED])->save();
        RunWorkflow::dispatch($run->id);

        $this->assertSame(WorkflowRun::SUCCEEDED, $run->fresh()->status);
        $this->assertSame(['remove'], array_column(RecordAction::$calls, 'node'));
    }

    public function test_workflows_that_start_each_other_stop_at_the_depth_limit_and_never_start_themselves(): void
    {
        $this->workflow($this->chain('trigger.event', ['event' => 'server.down'], [['test.record', ['label' => 'a', 'log' => 'server.up']]]), name: 'A');
        $this->workflow($this->chain('trigger.event', ['event' => 'server.up'], [['test.record', ['label' => 'b', 'log' => 'server.down']]]), name: 'B');
        $self = $this->workflow($this->chain('trigger.event', ['event' => 'waitlist.joined'], [['test.record', ['label' => 'self', 'log' => 'waitlist.joined']]]), name: 'Self');

        Audit::log('server.down');

        $this->assertSame(Limits::MAX_DEPTH + 1, WorkflowRun::query()->where('workflow_id', '!=', $self->id)->count());
        $this->assertSame(Limits::MAX_DEPTH, (int) WorkflowRun::query()->max('depth'));

        Audit::log('waitlist.joined');
        $this->assertSame(1, WorkflowRun::query()->where('workflow_id', $self->id)->count());
    }

    public function test_runs_wait_for_a_free_place_when_the_limit_is_reached(): void
    {
        $locks = [];
        for ($i = 0; $i < Limits::concurrency(); $i++) {
            $locks[] = tap(Cache::lock('clubarr:workflow-slot:'.$i, 60))->get();
        }
        $this->onEnded([['test.record', ['label' => 'queued']]]);

        Audit::log('member.access_ended', $this->anna);
        $this->assertSame(WorkflowRun::QUEUED, WorkflowRun::sole()->status);
        $this->assertSame([], RecordAction::$calls);

        foreach ($locks as $lock) {
            $lock->release();
        }
        (new RunWorkflow(WorkflowRun::sole()->id))->handle(app(Executor::class));
        $this->assertSame(WorkflowRun::SUCCEEDED, WorkflowRun::sole()->status);
    }

    public function test_a_run_left_running_by_a_restart_is_picked_up_and_finished_without_repeating_done_steps(): void
    {
        $workflow = $this->onEnded([['test.record', ['label' => 'done']], ['test.record', ['label' => 'interrupted']]]);
        $run = WorkflowRun::create(['workflow_id' => $workflow->id, 'workflow_version_id' => $workflow->active_version_id, 'status' => WorkflowRun::RUNNING,
            'trigger' => 'event', 'subject_type' => $this->anna->getMorphClass(), 'subject_id' => $this->anna->id, 'idempotency_key' => 'restart', 'cursor' => ['n1']]);
        WorkflowRunStep::create(['workflow_run_id' => $run->id, 'node_id' => 'n0', 'type' => 'test.record', 'status' => 'succeeded', 'attempt' => 1]);
        WorkflowRunStep::create(['workflow_run_id' => $run->id, 'node_id' => 'n1', 'type' => 'test.record', 'status' => 'running', 'attempt' => 1]);

        $this->tick();
        $this->assertSame(WorkflowRun::RUNNING, $run->fresh()->status, 'not stale yet');

        $this->travel(11)->minutes();
        $this->assertSame(1, $this->tick()['recovered']);

        $this->assertSame(WorkflowRun::SUCCEEDED, $run->fresh()->status);
        $this->assertSame(['interrupted'], array_column(RecordAction::$calls, 'node'));
    }

    public function test_a_schedule_runs_once_per_slot(): void
    {
        $this->travelTo(now()->setTime(7, 59));
        $this->workflow($this->chain('trigger.schedule', ['every' => 'daily', 'time' => '08:00'], [['test.record', ['label' => 'daily']]]));

        $this->tick();
        $this->assertSame(0, WorkflowRun::count());

        $this->travelTo(now()->setTime(8, 1));
        $this->tick();
        $this->tick();
        $this->travelTo(now()->setTime(17, 0));
        $this->tick();
        $this->assertSame(1, WorkflowRun::count());

        $this->travelTo(now()->addDay()->setTime(8, 0));
        $this->tick();
        $this->assertSame(2, WorkflowRun::count());
    }

    public function test_a_membership_window_runs_once_per_member_and_end_date(): void
    {
        $this->anna->forceFill(['access_expires_at' => now()->addDays(5)])->save();
        $later = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'Member-pass-1']);
        $later->forceFill(['access_expires_at' => now()->addDays(30)])->save();
        $this->workflow($this->chain('trigger.membership_window', ['when' => 'before', 'days' => 7], [['test.record', ['label' => 'remind']]]));

        $this->tick();
        $this->tick();
        $this->assertSame([['node' => 'remind', 'member' => $this->anna->id]], RecordAction::$calls);

        $this->anna->forceFill(['access_expires_at' => now()->addDays(6)])->save();
        $this->tick();
        $this->assertCount(2, RecordAction::$calls, 'a new end date reminds again');
    }

    public function test_a_destructive_sweep_over_the_limit_waits_for_approval_and_alerts(): void
    {
        foreach (range(1, Limits::sweep() + 2) as $i) {
            User::create(['name' => 'M'.$i, 'email' => "m{$i}@example.com", 'password' => 'Member-pass-1'])->forceFill(['access_expires_at' => now()->subDays(4)])->save();
        }
        $this->workflow($this->chain('trigger.membership_window', ['when' => 'after', 'days' => 3], [['test.destructive', ['label' => 'remove']]]));

        $counts = $this->tick();

        $this->assertSame(Limits::sweep() + 2, $counts['held']);
        $this->assertSame(Limits::sweep() + 2, WorkflowRun::query()->where('status', WorkflowRun::AWAITING_APPROVAL)->count());
        $this->assertSame([], RecordAction::$calls);
        $this->assertDatabaseHas('audit_logs', ['action' => 'workflow.sweep_held']);
    }

    public function test_turning_a_workflow_off_stops_its_runs_under_way(): void
    {
        $workflow = $this->onEnded([['flow.delay', ['amount' => 1, 'unit' => 'hours']], ['test.destructive', ['label' => 'remove']]]);
        Audit::log('member.access_ended', $this->anna);
        $this->assertSame(WorkflowRun::WAITING, WorkflowRun::sole()->status);

        app(Workflows::class)->disable($workflow);
        $this->travel(2)->hours();
        $this->tick();

        $this->assertSame(WorkflowRun::CANCELLED, WorkflowRun::sole()->status);
        $this->assertSame([], RecordAction::$calls);
    }

    public function test_a_run_whose_workflow_was_turned_off_another_way_does_not_act(): void
    {
        $workflow = $this->onEnded([['flow.delay', ['amount' => 1, 'unit' => 'hours']], ['test.destructive', ['label' => 'remove']]]);
        Audit::log('member.access_ended', $this->anna);
        $workflow->forceFill(['enabled' => false])->save();

        $this->travel(2)->hours();
        $this->tick();

        $this->assertSame(WorkflowRun::CANCELLED, WorkflowRun::sole()->status);
        $this->assertSame([], RecordAction::$calls);
    }

    public function test_a_workflow_started_by_a_failed_workflow_is_deeper_and_a_failing_one_never_restarts_itself(): void
    {
        $failing = $this->workflow($this->chain('trigger.event', ['event' => 'workflow.failed'], [['test.record', ['label' => 'x', 'fail' => 'permanent']]]), name: 'Fails on failures');
        $this->onEnded([['test.record', ['label' => 'y', 'fail' => 'permanent']]]);

        Audit::log('member.access_ended', $this->anna);

        $this->assertSame(1, WorkflowRun::query()->where('workflow_id', $failing->id)->count(), 'its own failure does not start it again');
        $this->assertSame(1, WorkflowRun::query()->where('workflow_id', $failing->id)->value('depth'));
    }

    public function test_a_condition_that_throws_never_picks_a_branch(): void
    {
        $graph = $this->chain('trigger.event', ['event' => 'member.access_ended'], [['test.answer', ['answer' => true, 'throw' => true, 'attempts' => 2]]]);
        $graph['nodes'][] = ['id' => 'no', 'type' => 'test.destructive', 'config' => ['label' => 'remove']];
        $graph['edges'][] = ['id' => 'f', 'source' => 'n0', 'target' => 'no', 'branch' => 'false'];
        $this->workflow($graph);

        Audit::log('member.access_ended', $this->anna);
        $this->assertSame(WorkflowRun::WAITING, WorkflowRun::sole()->status);
        $this->travel(61)->seconds();
        $this->tick();

        $this->assertSame(WorkflowRun::FAILED, WorkflowRun::sole()->status);
        $this->assertSame([], RecordAction::$calls);
    }

    public function test_a_run_stopped_while_it_goes_does_nothing_more_and_stays_stopped(): void
    {
        $this->onEnded([['test.record', ['label' => 'first', 'stop_run' => true]], ['test.record', ['label' => 'second']]]);

        Audit::log('member.access_ended', $this->anna);

        $this->assertSame(WorkflowRun::CANCELLED, WorkflowRun::sole()->status);
        $this->assertSame(['first'], array_column(RecordAction::$calls, 'node'));
    }

    public function test_many_events_at_once_for_a_destructive_workflow_wait_for_approval(): void
    {
        $this->onEnded([['test.destructive', ['label' => 'remove', 'require_approval' => false]]]);
        foreach (range(1, Limits::sweep() + 3) as $i) {
            Audit::log('member.access_ended', User::create(['name' => 'M'.$i, 'email' => "m{$i}@example.com", 'password' => 'Member-pass-1']));
        }

        $this->assertCount(Limits::sweep(), RecordAction::$calls);
        $this->assertSame(3, WorkflowRun::query()->where('status', WorkflowRun::AWAITING_APPROVAL)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'workflow.sweep_held')->count());
    }

    public function test_an_approved_window_run_checks_the_member_is_still_in_the_window(): void
    {
        $this->anna->forceFill(['access_expires_at' => now()->subDays(4)])->save();
        $workflow = $this->workflow($this->chain('trigger.membership_window', ['when' => 'after', 'days' => 3], [['test.destructive', ['label' => 'remove']]]));
        $run = app(Runs::class)->start($workflow, 'window', $this->anna, 'held', ['sweep' => 's'], status: WorkflowRun::AWAITING_APPROVAL);
        $this->anna->forceFill(['access_expires_at' => now()->addMonth()])->save();

        $run->forceFill(['status' => WorkflowRun::QUEUED, 'approved_at' => now()])->save();
        RunWorkflow::dispatch($run->id);

        $this->assertSame(WorkflowRun::CANCELLED, $run->fresh()->status);
        $this->assertSame([], RecordAction::$calls);
    }

    public function test_new_request_and_server_events_use_their_real_subjects_and_remain_idempotent(): void
    {
        $request = MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 42, 'title' => 'Film', 'cost' => 1, 'status' => 'queued']);
        $server = MediaServer::create(['name' => 'Silo', 'type' => 'silo', 'url' => 'http://silo.test', 'api_key' => 'secret']);
        $this->workflow($this->chain('trigger.event', ['event' => 'request.retry_scheduled'], [['test.record', ['label' => 'retry']]]), name: 'Retry');
        $this->workflow($this->chain('trigger.event', ['event' => 'server.library_sync_held'], [['test.record', ['label' => 'library']]]), name: 'Library');
        Audit::log('request.retry_scheduled', $request);
        Audit::log('server.library_sync_held', $server, ['missing' => 4]);
        app(EventBus::class)->record(AuditLog::query()->where('action', 'request.retry_scheduled')->sole());
        $this->assertSame(2, WorkflowRun::count());
        $this->assertSame([['node' => 'retry', 'member' => $this->anna->id], ['node' => 'library', 'member' => null]], RecordAction::$calls);
        $run = WorkflowRun::query()->where('subject_type', $server->getMorphClass())->sole();
        $this->assertSame($server->id, $run->subject_id);
        $this->assertSame(4, $run->context['event']['meta']['missing']);
    }

    public function test_stale_executor_snapshot_cannot_restart_a_cancelled_run(): void
    {
        $workflow = $this->onEnded([['test.record', ['label' => 'never']]]);
        $run = WorkflowRun::create(['workflow_id' => $workflow->id, 'workflow_version_id' => $workflow->active_version_id, 'status' => WorkflowRun::QUEUED,
            'trigger' => 'manual', 'idempotency_key' => 'stale-cancelled']);
        WorkflowRun::query()->whereKey($run->id)->update(['status' => WorkflowRun::CANCELLED, 'finished_at' => now()]);
        app(Executor::class)->advance($run);
        $this->assertSame(WorkflowRun::CANCELLED, $run->fresh()->status);
        $this->assertSame([], RecordAction::$calls);
        $this->assertSame(0, $run->steps()->count());
    }

    public function test_duplicate_worker_does_not_evaluate_a_condition_before_retry_is_due(): void
    {
        $graph = $this->chain('trigger.event', ['event' => 'member.access_ended'], [['test.answer', ['answer' => true, 'throw' => true, 'attempts' => 2]]]);
        $graph['nodes'][] = ['id' => 'no', 'type' => 'test.record', 'config' => ['label' => 'never']];
        $graph['edges'][] = ['id' => 'f', 'source' => 'n0', 'target' => 'no', 'branch' => 'false'];
        $this->workflow($graph);
        Audit::log('member.access_ended', $this->anna);
        $run = WorkflowRun::sole();
        $due = $run->resume_at;
        (new RunWorkflow($run->id))->handle(app(Executor::class));
        $this->assertSame(WorkflowRun::WAITING, $run->fresh()->status);
        $this->assertEquals($due, $run->fresh()->resume_at);
        $this->assertSame(1, $run->steps()->where('node_id', 'n0')->value('attempt'));
    }

    public function test_a_condition_error_cannot_continue_down_both_branches(): void
    {
        $graph = $this->chain('trigger.event', ['event' => 'member.access_ended'], [['test.answer', ['answer' => true, 'throw' => true, 'attempts' => 1, 'continue_on_error' => true]]]);
        foreach (['true', 'false'] as $branch) {
            $graph['nodes'][] = ['id' => $branch, 'type' => 'test.record', 'config' => ['label' => $branch]];
            $graph['edges'][] = ['id' => 'edge-'.$branch, 'source' => 'n0', 'target' => $branch, 'branch' => $branch];
        }
        $this->workflow($graph);
        Audit::log('member.access_ended', $this->anna);
        $this->assertSame(WorkflowRun::FAILED, WorkflowRun::sole()->status);
        $this->assertSame([], RecordAction::$calls);
    }

    public function test_request_subject_shares_the_members_execution_lock(): void
    {
        $request = MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 42, 'title' => 'Film', 'cost' => 1, 'status' => 'queued']);
        $this->workflow($this->chain('trigger.event', ['event' => 'request.retry_scheduled'], [['test.record', ['label' => 'request']]]));
        $lock = Cache::lock('clubarr:workflow-subject:'.$this->anna->getMorphClass().':'.$this->anna->id, 60);
        $this->assertTrue($lock->get());
        try {
            Audit::log('request.retry_scheduled', $request);
            $this->assertSame(WorkflowRun::WAITING, WorkflowRun::sole()->status);
            $this->assertSame([], RecordAction::$calls);
        } finally {
            $lock->release();
        }
        $this->travel(61)->seconds();
        $this->tick();
        $this->assertSame(WorkflowRun::SUCCEEDED, WorkflowRun::sole()->status);
        $this->assertSame(['request'], array_column(RecordAction::$calls, 'node'));
    }

    public function test_late_worker_failure_cannot_resume_a_run_waiting_for_approval(): void
    {
        $this->onEnded([['test.destructive', ['label' => 'remove', 'require_approval' => true]]]);
        Audit::log('member.access_ended', $this->anna);
        $run = WorkflowRun::sole();
        (new RunWorkflow($run->id))->failed(null);
        $this->assertSame(WorkflowRun::AWAITING_APPROVAL, $run->fresh()->status);
        $this->assertNull($run->fresh()->resume_at);
        $this->assertSame([], RecordAction::$calls);
    }

    public function test_waiting_run_keeps_its_original_version_after_a_workflow_edit(): void
    {
        $workflow = $this->onEnded([['test.record', ['label' => 'before']], ['flow.delay', ['amount' => 1, 'unit' => 'hours']], ['test.record', ['label' => 'original']]]);
        Audit::log('member.access_ended', $this->anna);
        $run = WorkflowRun::sole();
        $version = $run->workflow_version_id;
        $this->assertSame(WorkflowRun::WAITING, $run->status);
        app(Workflows::class)->save($workflow, $this->chain('trigger.event', ['event' => 'member.access_ended'], [['test.record', ['label' => 'new']]]));
        $this->assertNotSame($version, $workflow->fresh()->active_version_id);
        $this->travel(61)->minutes();
        $this->tick();
        $this->tick();
        (new RunWorkflow($run->id))->handle(app(Executor::class));
        $this->assertSame(WorkflowRun::SUCCEEDED, $run->fresh()->status);
        $this->assertSame($version, $run->fresh()->workflow_version_id);
        $this->assertSame(['before', 'original'], array_column(RecordAction::$calls, 'node'));
        Audit::log('member.access_ended', $this->anna);
        $this->assertSame(['before', 'original', 'new'], array_column(RecordAction::$calls, 'node'));
    }
}
