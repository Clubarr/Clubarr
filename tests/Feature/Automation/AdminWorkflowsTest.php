<?php

namespace Tests\Feature\Automation;

use App\Automation\Graph;
use App\Automation\Registry;
use App\Automation\Templates;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Models\WorkflowRunStep;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\Automation\BuildsWorkflows;
use Tests\Support\Automation\RecordAction;
use Tests\TestCase;

class AdminWorkflowsTest extends TestCase
{
    use BuildsWorkflows, RefreshDatabase;

    private User $admin;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerTestNodes();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = $this->staff(null, 'admin@example.com');
        $this->anna = User::create(['name' => 'Anna Berg', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
    }

    private function staff(?string $role, string $email): User
    {
        $user = new User(['name' => 'Staff '.($role ?? 'admin'), 'email' => $email, 'password' => 'Staff-pass-1234']);
        $user->is_admin = true;
        $user->admin_role = $role;
        $user->save();

        return $user;
    }

    private function as(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function valid(string $label = 'a'): array
    {
        return $this->chain('trigger.manual', [], [['test.record', ['label' => $label]]]);
    }

    public function test_only_staff_with_the_automation_permission_open_it(): void
    {
        $this->as($this->admin)->studio('/admin/workflows', 'AdminAutomation');
        $this->as($this->staff(AdminRole::OPERATOR, 'op@example.com'))->studio('/admin/workflows', 'AdminAutomation');
        foreach ([AdminRole::MODERATOR, AdminRole::AUDITOR, AdminRole::SUPPORT] as $i => $role) {
            $this->as($this->staff($role, "s{$i}@example.com"))->get('/admin/workflows')->assertForbidden();
        }
        $this->assertNotSame(200, $this->as($this->anna)->get('/admin/workflows')->status());
    }

    public function test_a_workflow_from_a_template_opens_in_the_builder_without_secrets(): void
    {
        MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'secret-api-key-123']);
        $this->as($this->admin)->post('/admin/workflows', ['name' => 'Reminders', 'template' => 'remind_before_end'])->assertRedirect();
        $workflow = Workflow::sole();
        $this->assertFalse($workflow->enabled);
        $this->assertSame('window', $workflow->trigger_type);

        $page = $this->studio('/admin/workflows/'.$workflow->id, 'AdminWorkflowBuilder')
            ->assertJsonPath('props.workflow.name', 'Reminders')
            ->assertJsonPath('props.workflow.errors', [])
            ->assertJsonPath('props.options.servers.0.name', 'Home');
        $this->assertContains('trigger.membership_window', array_column($page->json('props.catalogue'), 'type'));
        $this->assertStringNotContainsString('secret-api-key-123', $page->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'workflow.created']);
    }

    public function test_saving_makes_a_new_version_and_a_workflow_that_is_on_must_stay_valid(): void
    {
        $workflow = $this->workflow($this->valid());
        $this->as($this->admin)->put('/admin/workflows/'.$workflow->id, ['name' => 'Renamed', 'graph' => $this->valid('b'), 'note' => 'second'])->assertSessionHasNoErrors();
        $this->assertSame(2, $workflow->fresh()->activeVersion->number);
        $this->assertSame('Renamed', $workflow->fresh()->name);

        $this->put('/admin/workflows/'.$workflow->id, ['name' => 'Renamed', 'graph' => ['nodes' => [], 'edges' => []]])->assertSessionHasErrors('graph');
        $this->assertSame(2, $workflow->fresh()->activeVersion->number);

        $this->postJson('/admin/workflows/'.$workflow->id.'/check', ['graph' => ['nodes' => [], 'edges' => []]])->assertOk()->assertJsonStructure(['errors' => ['']]);

        $first = $workflow->versions()->where('number', 1)->sole();
        $this->post("/admin/workflows/{$workflow->id}/versions/{$first->id}/restore")->assertSessionHasNoErrors();
        $this->assertSame(3, $workflow->fresh()->activeVersion->number);
        $this->assertSame('a', $workflow->fresh()->activeVersion->graph['nodes'][1]['config']['label']);
    }

    public function test_turning_on_needs_a_valid_graph_and_turning_off_stops_runs(): void
    {
        $draft = $this->workflow(['nodes' => [], 'edges' => []], false);
        $this->as($this->admin)->post('/admin/workflows/'.$draft->id.'/enable')->assertSessionHasErrors('graph');
        $this->assertFalse($draft->fresh()->enabled);

        $workflow = $this->workflow($this->chain('trigger.manual', [], [['flow.delay', ['amount' => 1, 'unit' => 'hours']], ['test.record', ['label' => 'x']]]), false);
        $this->post('/admin/workflows/'.$workflow->id.'/enable')->assertSessionHasNoErrors();
        $this->post('/admin/workflows/'.$workflow->id.'/run', ['dry' => false, 'member' => $this->anna->id])->assertRedirect();
        $this->assertSame(WorkflowRun::WAITING, WorkflowRun::sole()->status);
        $this->post('/admin/workflows/'.$workflow->id.'/disable');
        $this->assertSame(WorkflowRun::CANCELLED, WorkflowRun::sole()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'workflow.disabled']);
    }

    public function test_a_dry_run_works_while_off_and_a_real_run_needs_it_on(): void
    {
        $workflow = $this->workflow($this->valid(), false);
        $this->as($this->admin)->post('/admin/workflows/'.$workflow->id.'/run', ['dry' => false])->assertSessionHasErrors('run');
        $this->assertSame(0, WorkflowRun::count());

        $response = $this->post('/admin/workflows/'.$workflow->id.'/run', ['dry' => true, 'member' => $this->anna->id]);
        $run = WorkflowRun::sole();
        $response->assertRedirect('/admin/workflows/runs/'.$run->id);
        $this->assertTrue($run->dry_run);
        $this->assertSame([], RecordAction::$calls);
        $this->studio('/admin/workflows/runs/'.$run->id, 'AdminWorkflowRun')->assertJsonPath('props.run.subject', 'Anna Berg')->assertJsonPath('props.steps.1.status', 'preview');

        $this->post('/admin/workflows/'.$workflow->id.'/run', ['dry' => true, 'member' => $this->admin->id])->assertSessionHasErrors('member');
    }

    public function test_export_and_import_keep_the_graph_but_never_ids_that_are_not_here(): void
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $graph = $this->chain('trigger.event', ['event' => 'member.access_ended'], [['action.disable_account', ['server' => $server->id]], ['test.record', ['label' => 'x']]]);
        $workflow = $this->workflow($graph, false, 'Grace');

        $export = $this->as($this->admin)->get('/admin/workflows/'.$workflow->id.'/export')->assertOk()->streamedContent();
        $this->assertSame('clubarr-workflow', json_decode($export, true)['format']);

        $other = str_replace('"server": '.$server->id, '"server": 9999', $export);
        $this->post('/admin/workflows/import', ['file' => UploadedFile::fake()->createWithContent('w.json', $other)])->assertRedirect();
        $imported = Workflow::query()->latest('id')->first();
        $this->assertSame(['Grace', false], [$imported->name, $imported->enabled]);
        $this->assertArrayNotHasKey('server', $imported->activeVersion->graph['nodes'][1]['config']);

        $this->post('/admin/workflows/import', ['file' => UploadedFile::fake()->createWithContent('x.json', '{"hello":1}')])->assertSessionHasErrors('file');
        $this->assertDatabaseHas('audit_logs', ['action' => 'workflow.imported']);
    }

    public function test_a_held_sweep_is_approved_all_at_once_and_a_run_can_be_stopped(): void
    {
        $workflow = $this->workflow($this->chain('trigger.manual', [], [['test.destructive', ['label' => 'remove', 'require_approval' => true]]]));
        $make = fn (string $key, string $sweep) => WorkflowRun::create(['workflow_id' => $workflow->id, 'workflow_version_id' => $workflow->active_version_id,
            'status' => WorkflowRun::AWAITING_APPROVAL, 'trigger' => 'window', 'subject_type' => $this->anna->getMorphClass(), 'subject_id' => $this->anna->id,
            'idempotency_key' => $key, 'context' => ['sweep' => $sweep]]);
        $a = $make('a', 's1');
        $make('b', 's1');
        $other = $make('c', 's2');

        $this->as($this->admin)->post('/admin/workflows/runs/'.$a->id.'/approve', ['all' => true])->assertSessionHasNoErrors();

        $this->assertSame(2, WorkflowRun::query()->where('status', WorkflowRun::SUCCEEDED)->count());
        $this->assertCount(2, RecordAction::$calls);
        $this->assertSame(WorkflowRun::AWAITING_APPROVAL, $other->fresh()->status);
        $this->assertSame($this->admin->id, $a->fresh()->approved_by);

        $this->post('/admin/workflows/runs/'.$other->id.'/cancel')->assertSessionHasNoErrors();
        $this->assertSame(WorkflowRun::CANCELLED, $other->fresh()->status);
        $this->post('/admin/workflows/runs/'.$other->id.'/approve')->assertSessionHasErrors('run');
        $this->post('/admin/workflows/runs/'.$other->id.'/retry')->assertSessionHasErrors('run');
        $this->assertSame(WorkflowRun::CANCELLED, $other->fresh()->status, 'a stopped held run is never run without approval');
    }

    public function test_a_failed_run_is_tried_again_from_the_step_that_failed(): void
    {
        $workflow = $this->workflow($this->chain('trigger.manual', [], [['test.record', ['label' => 'ok']], ['test.record', ['label' => 'flaky', 'attempts' => 1]]]));
        RecordAction::$failures['flaky'] = 1;
        $this->as($this->admin)->post('/admin/workflows/'.$workflow->id.'/run', ['dry' => false, 'member' => $this->anna->id]);
        $run = WorkflowRun::sole();
        $this->assertSame(WorkflowRun::FAILED, $run->status);

        $this->post('/admin/workflows/runs/'.$run->id.'/retry')->assertSessionHasNoErrors();

        $this->assertSame(WorkflowRun::SUCCEEDED, $run->fresh()->status);
        $this->assertSame(['ok', 'flaky'], array_column(RecordAction::$calls, 'node'), 'the first step is not repeated');
        $this->assertSame(WorkflowRunStep::SUCCEEDED, $run->steps()->where('node_id', 'n1')->value('status'));
        $this->post('/admin/workflows/runs/'.$run->id.'/retry')->assertSessionHasErrors('run');
    }

    public function test_the_dashboard_shows_real_numbers_and_filters_runs(): void
    {
        $workflow = $this->workflow($this->valid(), name: 'Daily');
        $this->as($this->admin)->post('/admin/workflows/'.$workflow->id.'/run', ['dry' => false, 'member' => $this->anna->id]);
        RecordAction::$failures['a'] = 5;
        $this->workflow($this->chain('trigger.manual', [], [['test.record', ['label' => 'a', 'attempts' => 1]]]), name: 'Broken');
        $broken = Workflow::query()->where('name', 'Broken')->sole();
        $this->post('/admin/workflows/'.$broken->id.'/run', ['dry' => false]);

        $page = $this->studio('/admin/workflows', 'AdminAutomation')
            ->assertJsonPath('props.stats.active', 2)->assertJsonPath('props.stats.succeeded', 1)->assertJsonPath('props.stats.failed', 1)->assertJsonPath('props.stats.successRate', 50);
        $this->assertCount(2, $page->json('props.runs.data'));
        $this->studio('/admin/workflows?status=failed', 'AdminAutomation')->assertJsonPath('props.runs.data.0.workflow', 'Broken')->assertJsonCount(1, 'props.runs.data');
        $this->studio('/admin/workflows?q=Anna', 'AdminAutomation')->assertJsonPath('props.runs.data.0.workflow', 'Daily')->assertJsonCount(1, 'props.runs.data');
    }

    public function test_the_member_picker_shows_emails_only_to_staff_who_may_see_members(): void
    {
        $this->as($this->admin)->getJson('/admin/workflows/members?q=ann')->assertJsonPath('members.0.email', 'anna@example.com');
        $this->as($this->staff(AdminRole::OPERATOR, 'op@example.com'))->getJson('/admin/workflows/members?q=ann')
            ->assertJsonPath('members.0.name', 'Anna Berg')->assertJsonPath('members.0.email', null);
        $this->getJson('/admin/workflows/members?q=anna@')->assertJsonCount(0, 'members');
    }

    public function test_a_workflow_never_does_more_than_its_editor_may_do_by_hand(): void
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $disable = $this->chain('trigger.event', ['event' => 'member.access_ended'], [['action.disable_member', ['require_approval' => false]]]);
        $sync = $this->chain('trigger.schedule', ['every' => 'daily', 'time' => '03:00'], [['action.sync_server', ['server' => $server->id]]]);
        $operator = $this->staff(AdminRole::OPERATOR, 'op@example.com');

        $mine = $this->workflow($sync, false, 'Mine');
        $this->as($operator)->put('/admin/workflows/'.$mine->id, ['name' => 'Mine', 'graph' => $sync])->assertSessionHasNoErrors();
        $this->post('/admin/workflows/'.$mine->id.'/enable')->assertSessionHasNoErrors();
        $this->put('/admin/workflows/'.$mine->id, ['name' => 'Mine', 'graph' => $disable])->assertSessionHasErrors('graph');
        $this->assertSame(1, $mine->fresh()->activeVersion->graph['nodes'][1]['type'] === 'action.sync_server' ? 1 : 0);

        $theirs = $this->workflow($disable, false, 'Admin\'s');
        $this->post('/admin/workflows/'.$theirs->id.'/enable')->assertSessionHasErrors('graph');
        $this->post('/admin/workflows/'.$theirs->id.'/run', ['dry' => false, 'member' => $this->anna->id])->assertSessionHasErrors('graph');
        $this->post('/admin/workflows', ['name' => 'X', 'template' => 'remind_before_end'])->assertSessionHasErrors('graph');
        $allowed = collect($this->studio('/admin/workflows/'.$theirs->id, 'AdminWorkflowBuilder')->json('props.catalogue'))->pluck('allowed', 'type');
        $this->assertFalse($allowed['action.disable_member']);
        $this->assertTrue($allowed['action.sync_server']);
        $this->assertFalse($theirs->fresh()->enabled);
    }

    public function test_control_center_counts_real_runs_and_separates_older_open_runs(): void
    {
        $workflow = $this->workflow($this->valid());
        $make = fn (string $key, string $status, bool $dry = false) => WorkflowRun::create([
            'workflow_id' => $workflow->id, 'workflow_version_id' => $workflow->active_version_id,
            'status' => $status, 'trigger' => 'manual', 'idempotency_key' => $key, 'dry_run' => $dry,
            'resume_at' => $status === WorkflowRun::WAITING ? now()->addHour() : null,
        ]);
        $failed = $make('real-failed', WorkflowRun::FAILED);
        $make('test-failed', WorkflowRun::FAILED, true);
        $make('test-approval', WorkflowRun::AWAITING_APPROVAL, true);
        $make('test-waiting', WorkflowRun::WAITING, true);
        $approval = $make('real-approval', WorkflowRun::AWAITING_APPROVAL);
        $approval->forceFill(['created_at' => now()->subMinute()])->save();
        $old = $make('real-waiting', WorkflowRun::WAITING);
        $old->forceFill(['created_at' => now()->subDays(10)])->save();
        $page = $this->as($this->admin)->studio('/admin/workflows?status=failed', 'AdminAutomation')
            ->assertJsonPath('props.stats.runs', 2)
            ->assertJsonPath('props.stats.failed', 1)
            ->assertJsonPath('props.stats.approvals', 1)
            ->assertJsonPath('props.stats.waiting', 1)
            ->assertJsonPath('props.stats.open.waiting', 1)
            ->assertJsonPath('props.stats.open.awaiting_approval', 1)
            ->assertJsonPath('props.workflows.0.failed', 1)
            ->assertJsonPath('props.workflows.0.lastRunAt', $failed->created_at->toIso8601String())
            ->assertJsonCount(1, 'props.runs.data')
            ->assertJsonCount(1, 'props.upcoming');
        $this->assertSame(WorkflowRun::WAITING, $old->fresh()->status);
    }

    public function test_operator_cannot_save_request_quota_action_without_member_management_permission(): void
    {
        $workflow = $this->workflow($this->valid(), false);
        $operator = $this->staff(AdminRole::OPERATOR, 'quota-operator@example.com');
        $graph = $this->chain('trigger.manual', [], [['action.set_request_quota', ['limit' => 2, 'require_approval' => true]]]);
        $this->as($operator)->put('/admin/workflows/'.$workflow->id, ['name' => $workflow->name, 'graph' => $graph])->assertSessionHasErrors('graph');
        $this->assertSame(1, $workflow->fresh()->activeVersion->number);
    }

    public function test_template_library_previews_requirements_and_permission_restrictions(): void
    {
        $page = $this->as($this->admin)->studio('/admin/workflows', 'AdminAutomation');
        $templates = collect($page->json('props.templates'))->keyBy('key');
        $this->assertSame('Requests', $templates['review_quota_after_refund']['category']);
        $this->assertTrue($templates['review_quota_after_refund']['allowed']);
        $this->assertTrue($templates['review_quota_after_refund']['approval']);
        $this->assertCount(3, $templates['review_quota_after_refund']['steps']);
        $this->assertNotEmpty($templates['nightly_sync']['setup']);
        $this->assertArrayNotHasKey('graph', $templates['review_quota_after_refund']);

        $operator = $this->staff(AdminRole::OPERATOR, 'templates-op@example.com');
        $restricted = collect($this->as($operator)->studio('/admin/workflows', 'AdminAutomation')->json('props.templates'))->keyBy('key');
        $this->assertFalse($restricted['review_quota_after_refund']['allowed']);
        $this->as($operator)->post('/admin/workflows', ['name' => 'Restricted', 'template' => 'review_quota_after_refund'])->assertSessionHasErrors('graph');
        $this->assertSame(0, Workflow::count());
    }

    public function test_new_templates_are_valid_drafts_and_do_not_execute_on_install(): void
    {
        $keys = ['server_recovered', 'library_sync_review', 'request_retry_alert', 'review_quota_after_refund', 'extension_declined_notice'];
        foreach ($keys as $key) {
            $template = Templates::get($key);
            $this->assertNotNull($template);
            $this->assertSame([], Graph::from($template['graph'])->errors(app(Registry::class)), $key);
            $this->as($this->admin)->post('/admin/workflows', ['name' => $key, 'template' => $key])->assertRedirect();
        }
        $this->assertSame(count($keys), Workflow::query()->where('enabled', false)->count());
        $this->assertSame(0, WorkflowRun::count());
    }

    public function test_run_monitoring_distinguishes_queued_and_started_runs_and_restricted_actions(): void
    {
        $workflow = $this->workflow($this->chain('trigger.manual', [], [['action.set_request_quota', ['limit' => 5, 'require_approval' => true]]]));
        $run = WorkflowRun::create([
            'workflow_id' => $workflow->id, 'workflow_version_id' => $workflow->active_version_id,
            'status' => WorkflowRun::QUEUED, 'trigger' => 'manual', 'idempotency_key' => 'monitor',
        ]);
        $path = '/admin/workflows/runs/'.$run->id;
        $this->as($this->admin)->studio($path, 'AdminWorkflowRun')
            ->assertJsonPath('props.run.startedAt', null)
            ->assertJsonPath('props.run.canManage', true)
            ->assertJsonPath('props.run.workflowEnabled', true);
        $started = now()->subMinute();
        $run->forceFill(['status' => WorkflowRun::AWAITING_APPROVAL, 'started_at' => $started])->save();
        $this->as($this->staff(AdminRole::OPERATOR, 'monitor-op@example.com'))->studio($path, 'AdminWorkflowRun')
            ->assertJsonPath('props.run.startedAt', $run->fresh()->started_at->toIso8601String())
            ->assertJsonPath('props.run.canManage', false)
            ->assertJsonPath('props.run.status', WorkflowRun::AWAITING_APPROVAL);
        $workflow->forceFill(['enabled' => false])->save();
        $this->as($this->admin)->studio($path, 'AdminWorkflowRun')
            ->assertJsonPath('props.run.workflowEnabled', false);
    }

    public function test_quota_template_is_disabled_on_install_and_preview_does_not_change_member(): void
    {
        $this->anna->forceFill(['request_limit' => 0, 'seerr_access' => true])->save();
        $this->as($this->admin)->post('/admin/workflows', ['name' => 'Quota review', 'template' => 'review_quota_after_refund'])->assertRedirect();
        $workflow = Workflow::sole();
        $this->assertFalse($workflow->enabled);
        $this->post('/admin/workflows/'.$workflow->id.'/run', ['dry' => true, 'member' => $this->anna->id])->assertRedirect();
        $run = WorkflowRun::sole();
        $this->assertTrue($run->dry_run);
        $this->assertSame(WorkflowRun::SUCCEEDED, $run->status);
        $this->assertSame(0, $this->anna->fresh()->request_limit);
        $this->assertNull($this->anna->fresh()->request_overrides);
        $this->assertSame(WorkflowRunStep::PREVIEW, $run->steps()->where('type', 'action.set_request_quota')->value('status'));
        $this->studio('/admin/workflows/runs/'.$run->id, 'AdminWorkflowRun')
            ->assertJsonPath('props.run.dry', true)
            ->assertJsonPath('props.run.canRetryRun', false);
        $this->studio('/admin/workflows', 'AdminAutomation')
            ->assertJsonPath('props.stats.runs', 0)
            ->assertJsonPath('props.stats.approvals', 0);
    }
}
