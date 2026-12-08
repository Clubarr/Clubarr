<?php

namespace Tests\Feature\Automation;

use App\Automation\Nodes\Actions\SetRequestQuota;
use App\Automation\Nodes\Conditions\RequestQuota;
use App\Automation\Nodes\Conditions\RequestState;
use App\Automation\RunContext;
use App\Automation\Runs;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Jobs\RunWorkflow;
use App\Jobs\SendAdminAlert;
use App\Models\Invitation;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\WorkflowRun;
use App\Notifications\MemberNote;
use App\Services\InvitationMaker;
use App\Services\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Automation\BuildsWorkflows;
use Tests\Support\Automation\RecordAction;
use Tests\TestCase;

/** Every action and condition against real drivers, with the servers faked over HTTP. */
class ActionsTest extends TestCase
{
    use BuildsWorkflows, RefreshDatabase;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerTestNodes();
        Http::preventStrayRequests();
        $this->anna = User::create(['name' => 'Anna Berg', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->anna->forceFill(['access_expires_at' => now()->addDays(10)])->save();
    }

    private function server(ServerType $type, string $host): MediaServer
    {
        return MediaServer::create(['type' => $type, 'name' => $type->label(), 'url' => 'http://'.$host, 'api_key' => 'k',
            'settings' => $type === ServerType::Plex ? ['machine_id' => 'home'] : null]);
    }

    private function account(MediaServer $server, string $remote, AccountStatus $status = AccountStatus::Active): ServerAccount
    {
        return $this->anna->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => $remote, 'remote_username' => 'anna', 'status' => $status]);
    }

    /**
     * Runs the steps for Anna (or the subject) and gives back the run.
     *
     * @param  list<array{0: string, 1: array<string, mixed>}>  $steps
     * @param  array<string, mixed>  $context
     */
    private function go(array $steps, bool $dry = false, array $context = [], ?Model $subject = null): WorkflowRun
    {
        $workflow = $this->workflow($this->chain('trigger.manual', [], $steps));
        $run = app(Runs::class)->start($workflow, 'manual', $subject ?? $this->anna, 'manual:'.uniqid(), $context, dryRun: $dry);

        return $run->fresh();
    }

    private function fakeJellyfin(string $host = 'jf.local'): void
    {
        Http::fake([
            "$host/Users/*/Policy" => Http::response(null, 204),
            "$host/Users/*" => fn (Request $r) => $r->method() === 'DELETE' ? Http::response(null, 204) : Http::response(['Id' => 'jf-anna', 'Policy' => ['IsAdministrator' => false, 'IsDisabled' => false]]),
        ]);
    }

    public function test_jellyfin_disable_enable_libraries_and_remove(): void
    {
        $server = $this->server(ServerType::Jellyfin, 'jf.local');
        $account = $this->account($server, 'jf-anna');
        $this->fakeJellyfin();

        $this->assertSame(WorkflowRun::SUCCEEDED, $this->go([['action.disable_account', ['server' => $server->id, 'require_approval' => false]]])->status);
        $this->assertSame(AccountStatus::Disabled, $account->fresh()->status);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/Users/jf-anna/Policy') && $r['IsDisabled'] === true);

        $this->assertSame(WorkflowRun::SUCCEEDED, $this->go([['action.enable_account', ['server' => $server->id]]])->status, (string) WorkflowRun::query()->latest('id')->value('error'));
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);

        $this->go([['action.set_libraries', ['server' => $server->id, 'libraries' => ['l1'], 'require_approval' => false]]]);
        $this->assertSame(['l1'], $account->fresh()->library_ids);

        $this->go([['action.remove_account', ['server' => $server->id, 'require_approval' => false]]]);
        $this->assertNull($account->fresh());
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/Users/jf-anna'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.removed']);
    }

    public function test_emby_plex_and_silo_disable_the_way_each_server_works(): void
    {
        $emby = $this->server(ServerType::Emby, 'emby.local');
        $plex = $this->server(ServerType::Plex, 'plex.local');
        $silo = $this->server(ServerType::Silo, 'silo.local');
        $this->account($emby, 'jf-anna');
        $this->account($plex, '42');
        $this->account($silo, 'u5');
        $this->fakeJellyfin('emby.local');
        Http::fake([
            'clients.plex.tv/api/v2/shared_servers/owned/accepted' => Http::response([['id' => 3, 'invitedId' => 42, 'machineIdentifier' => 'home']]),
            'clients.plex.tv/api/v2/shared_servers/3' => Http::response(null, 204),
            'silo.local/api/v2/admin/users/u5' => Http::response(['id' => 'u5', 'username' => 'anna', 'role' => 'user', 'enabled' => true], 200, ['ETag' => '"v1"']),
        ]);

        $run = $this->go(array_map(fn (MediaServer $s) => ['action.disable_account', ['server' => $s->id, 'require_approval' => false]], [$emby, $plex, $silo]));

        $this->assertSame(WorkflowRun::SUCCEEDED, $run->status, (string) $run->error);
        $this->assertSame(0, $this->anna->serverAccounts()->where('status', AccountStatus::Active)->count());
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), 'emby.local/Users/jf-anna/Policy'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/shared_servers/3'));
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_contains($r->url(), 'silo.local/api/v2/admin/users/u5') && $r['enabled'] === false);
    }

    public function test_a_server_that_does_not_answer_is_retried_and_a_missing_user_fails_at_once(): void
    {
        $server = $this->server(ServerType::Jellyfin, 'jf.local');
        $this->account($server, 'jf-anna');
        Http::fake(['jf.local/*' => Http::response('down', 503)]);

        $run = $this->go([['action.disable_account', ['server' => $server->id, 'require_approval' => false]]]);
        $this->assertSame(WorkflowRun::WAITING, $run->status);
        $this->assertSame('retrying', $run->steps()->where('node_id', 'n0')->value('status'));

        $other = $this->server(ServerType::Jellyfin, 'other.local');
        $missing = $this->go([['action.disable_account', ['server' => $other->id, 'require_approval' => false]]]);
        $this->assertSame(WorkflowRun::FAILED, $missing->status);
        $this->assertStringContainsString('has no user on', (string) $missing->error);
    }

    public function test_a_dry_run_of_a_removal_calls_no_server(): void
    {
        $server = $this->server(ServerType::Jellyfin, 'jf.local');
        $account = $this->account($server, 'jf-anna');

        $run = $this->go([['action.remove_account', ['server' => $server->id]], ['action.end_access', []]], dry: true);

        $this->assertSame(WorkflowRun::SUCCEEDED, $run->status);
        $this->assertStringContainsString('Would delete the user anna on Jellyfin', $run->steps()->where('node_id', 'n0')->value('output')['summary']);
        $this->assertNotNull($account->fresh());
        $this->assertTrue($this->anna->fresh()->access_expires_at->isFuture());
        Http::assertNothingSent();
    }

    public function test_membership_actions(): void
    {
        $server = $this->server(ServerType::Jellyfin, 'jf.local');
        $account = $this->account($server, 'jf-anna');
        $this->fakeJellyfin();
        $end = $this->anna->access_expires_at;

        $this->go([['action.extend_access', ['days' => 30]]]);
        $this->assertSame($end->copy()->addDays(30)->toDateString(), $this->anna->fresh()->access_expires_at->toDateString(), 'counted from the end');

        $this->go([['action.end_access', ['require_approval' => false]]]);
        $this->assertTrue($this->anna->fresh()->hasAccessExpired());
        $this->assertSame(AccountStatus::Disabled, $account->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.access_ended', 'subject_id' => $this->anna->id]);

        $this->go([['action.extend_access', ['days' => 5]]]);
        $this->assertSame(now()->addDays(5)->toDateString(), $this->anna->fresh()->access_expires_at->toDateString(), 'from today once ended');

        $this->go([['action.disable_member', ['require_approval' => false]]]);
        $this->assertNotNull($this->anna->fresh()->disabled_at);
        $this->go([['action.enable_member', []], ['action.inactivity_grace', ['days' => 14]]]);
        $this->assertNull($this->anna->fresh()->disabled_at);
        $this->assertSame(now()->addDays(14)->toDateString(), $this->anna->fresh()->inactivity_grace_until->toDateString());
    }

    public function test_notify_the_member_with_placeholders_and_alert_the_admins(): void
    {
        Notification::fake();
        Bus::fake([SendAdminAlert::class]);
        app(SiteSettings::class)->set(['mail_enabled' => '1', 'alerts_ntfy_url' => 'https://ntfy.example/club', 'site_name' => 'Kino']);

        $run = $this->go([
            ['action.notify_member', ['kind' => 'membership', 'subject' => 'Hi {first_name}', 'text' => 'Your access ends {ends}.']],
            ['action.alert_admins', ['text' => '{name} was told by {workflow}']],
        ]);

        $this->assertSame(WorkflowRun::SUCCEEDED, $run->status, (string) $run->error);
        Notification::assertSentTo($this->anna, MemberNote::class, fn (MemberNote $n) => $n->toMail($this->anna)->subject === 'Kino: Hi Anna');
        Bus::assertDispatched(SendAdminAlert::class, fn (SendAdminAlert $job) => $job->text === 'Kino: Anna Berg was told by Test' && $job->channel === 'ntfy');
    }

    public function test_the_member_who_turned_a_kind_off_is_not_mailed(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        $this->anna->forceFill(['notification_preferences' => ['membership' => ['mail' => false]]])->save();

        $this->go([['action.notify_member', ['kind' => 'membership', 'subject' => 'Hi', 'text' => 'x']]]);

        Notification::assertNothingSent();
    }

    public function test_an_invitation_from_a_template_is_made_for_one_use_and_mailed(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        $server = $this->server(ServerType::Jellyfin, 'jf.local');
        [$template] = app(InvitationMaker::class)->create(['label' => 'Friends', 'access_days' => 30], [$server->id => ['library_ids' => null]], null, template: true);

        $run = $this->go([['action.invite', ['template' => $template->id, 'days' => 7]]]);

        $this->assertSame(WorkflowRun::SUCCEEDED, $run->status, (string) $run->error);
        $made = Invitation::query()->where('is_template', false)->sole();
        $this->assertSame([1, 'Anna Berg', $server->id], [$made->max_uses, $made->label, $made->mediaServers()->value('media_servers.id')]);
        $this->assertSame(now()->addDays(7)->toDateString(), $made->expires_at->toDateString());
    }

    public function test_invitation_automation_refuses_a_broken_template_before_delivery(): void
    {
        Notification::fake();
        $server = $this->server(ServerType::Jellyfin, 'jf.local');
        [$template] = app(InvitationMaker::class)->create(['label' => 'Broken'], [$server->id => ['library_ids' => '["removed"]']], null, template: true);
        $run = $this->go([['action.invite', ['template' => $template->id, 'days' => 7]]]);

        $this->assertSame(WorkflowRun::FAILED, $run->status);
        $this->assertSame(0, Invitation::query()->where('is_template', false)->count());
        Notification::assertNothingSent();
    }

    public function test_a_seerr_request_made_through_clubarr_is_approved_or_declined(): void
    {
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.local', 'seerr_api_key' => 'sk']);
        Http::fake(['seerr.local/api/v1/request/55/*' => Http::response(['id' => 55])]);
        $request = MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 603, 'title' => 'The Matrix', 'seerr_request_id' => 55]);
        $event = ['event' => ['id' => 1, 'action' => 'request.made', 'meta' => ['request' => $request->id]]];

        $this->assertSame(WorkflowRun::SUCCEEDED, $this->go([['action.seerr_decide', ['decision' => 'decline']]], context: $event)->status);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/v1/request/55/decline'));
        $this->assertSame('declined', $request->fresh()->status);

        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $notHis = $this->go([['action.seerr_decide', ['decision' => 'approve']]], context: $event, subject: $bob);
        $this->assertSame(WorkflowRun::FAILED, $notHis->status, 'only the member\'s own request');
    }

    public function test_conditions(): void
    {
        $server = $this->server(ServerType::Silo, 'silo.local');
        $group = MemberGroup::create(['name' => 'Family']);
        $this->anna->groups()->attach($group);
        $ask = function (string $type, array $config, array $context = []): string {
            RecordAction::reset();
            $graph = $this->chain('trigger.manual', [], [[$type, $config]]);
            $graph['nodes'][] = ['id' => 'yes', 'type' => 'test.record', 'config' => ['label' => 'yes']];
            $graph['nodes'][] = ['id' => 'no', 'type' => 'test.record', 'config' => ['label' => 'no']];
            $graph['edges'][] = ['id' => 'y', 'source' => 'n0', 'target' => 'yes', 'branch' => 'true'];
            $graph['edges'][] = ['id' => 'f', 'source' => 'n0', 'target' => 'no', 'branch' => 'false'];
            app(Runs::class)->start($this->workflow($graph), 'manual', $this->anna, 'c:'.uniqid(), $context);

            return RecordAction::$calls[0]['node'];
        };

        $this->assertSame('yes', $ask('condition.member_access', ['check' => 'active']));
        $this->assertSame('yes', $ask('condition.member_access', ['check' => 'ends_within', 'days' => 14]));
        $this->assertSame('no', $ask('condition.member_access', ['check' => 'ends_within', 'days' => 7]));
        $this->assertSame('yes', $ask('condition.member_group', ['group' => $group->id]));
        $this->assertSame('yes', $ask('condition.member_account', ['server' => $server->id, 'state' => 'none']));
        $this->assertSame('yes', $ask('condition.server_state', ['server' => $server->id, 'check' => 'type', 'type' => 'silo']));
        $this->assertSame('no', $ask('condition.server_state', ['server' => $server->id, 'check' => 'can', 'capability' => 'libraries.set']));
        $event = ['event' => ['id' => 9, 'action' => 'account.disabled', 'meta' => ['server' => 'Silo', 'reason' => 'inactivity']]];
        $this->assertSame('yes', $ask('condition.event_field', ['field' => 'reason', 'operator' => 'equals', 'value' => 'Inactivity'], $event));
        $this->assertSame('no', $ask('condition.event_field', ['field' => 'server', 'operator' => 'contains', 'value' => 'plex'], $event));
        $this->travelTo(now()->next('Saturday')->setTime(12, 0));
        $this->assertSame('no', $ask('condition.time_window', ['weekdays' => [1, 2, 3, 4, 5], 'from' => '09:00', 'to' => '17:00']));
    }

    public function test_request_quota_action_previews_and_requires_approval_before_setting_an_override(): void
    {
        $this->anna->forceFill(['request_limit' => 5, 'seerr_access' => true, 'request_overrides' => ['seerr_access']])->save();
        $steps = [['action.set_request_quota', ['limit' => 2, 'require_approval' => true]]];
        $this->assertSame(WorkflowRun::SUCCEEDED, $this->go($steps, dry: true)->status);
        $this->assertSame(5, $this->anna->fresh()->request_limit);
        $run = $this->go($steps);
        $this->assertSame(WorkflowRun::AWAITING_APPROVAL, $run->status);
        $this->assertSame(5, $this->anna->fresh()->request_limit);
        $run->forceFill(['approved_at' => now(), 'status' => WorkflowRun::QUEUED])->save();
        RunWorkflow::dispatch($run->id);
        $this->assertSame(WorkflowRun::SUCCEEDED, $run->fresh()->status, (string) $run->fresh()->error);
        $member = $this->anna->fresh();
        $this->assertSame(2, $member->request_limit);
        $this->assertTrue($member->seerr_access);
        $this->assertEqualsCanonicalizing(['seerr_access', 'request_limit'], $member->request_overrides);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.updated', 'subject_id' => $member->id]);
        $this->assertNotEmpty((new SetRequestQuota)->validate(['limit' => 1, 'require_approval' => false]));
        Http::assertNothingSent();
    }

    public function test_request_conditions_use_saved_quota_and_request_state_without_provider_calls(): void
    {
        $this->anna->forceFill(['request_limit' => 3, 'seerr_access' => true])->save();
        $request = MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 42, 'title' => 'Film', 'cost' => 3, 'status' => 'processing']);
        $context = new RunContext(new WorkflowRun, $request);
        $quota = new RequestQuota;
        $state = new RequestState;
        $this->assertTrue($quota->test($context, ['check' => 'exhausted']));
        $this->assertFalse($quota->test($context, ['check' => 'remaining_at_least', 'units' => 1]));
        $this->assertTrue($state->test($context, ['state' => 'processing']));
        $request->update(['status' => 'available', 'refunded_units' => 1]);
        $this->assertTrue($quota->test($context, ['check' => 'remaining_at_least', 'units' => 1]));
        $this->assertTrue($state->test($context, ['state' => 'available']));
        $this->anna->forceFill(['request_limit' => null])->save();
        $this->assertTrue($quota->test($context, ['check' => 'unlimited']));
        $this->anna->forceFill(['seerr_access' => false])->save();
        $this->assertFalse($quota->test($context, ['check' => 'unlimited']));
        $this->assertFalse($state->test(new RunContext(new WorkflowRun, $this->anna), ['state' => 'available']));
        Http::assertNothingSent();
    }
}
