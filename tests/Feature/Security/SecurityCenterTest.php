<?php

namespace Tests\Feature\Security;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\AccessPolicy;
use App\Models\AuditLog;
use App\Models\EnforcementAction;
use App\Models\MediaServer;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\SecurityEvent;
use App\Models\StaffRole;
use App\Models\User;
use App\Security\Enforcer;
use App\Services\LoginGuard;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $anna;

    private MediaServer $jf;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['jf.local/Users/*' => Http::response(['Policy' => ['IsAdministrator' => false]]), '*' => Http::response('', 204)]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->jf = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Jellyfin', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna->serverAccounts()->create(['media_server_id' => $this->jf->id, 'remote_id' => 'jf-anna', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
    }

    private function device(array $extra = []): MemberDevice
    {
        return MemberDevice::create($extra + ['user_id' => $this->anna->id, 'media_server_id' => $this->jf->id, 'device_key' => 'tv'.uniqid(), 'name' => 'Living room', 'last_ip' => '81.2.69.160',
            'first_seen_at' => now()->subDay(), 'last_seen_at' => now()]);
    }

    public function test_only_staff_with_the_security_permission_get_in(): void
    {
        $moderator = User::create(['name' => 'Mod', 'email' => 'mod@example.com', 'password' => 'Staff-pass-1234']);
        $moderator->forceFill(['is_admin' => true, 'admin_role' => AdminRole::MODERATOR])->save();
        $this->actingAs($moderator)->get('/admin/security')->assertForbidden();
        $this->actingAs($moderator)->get('/admin/security/policies')->assertForbidden();
        $this->actingAs($this->anna)->get('/admin/security')->assertRedirect();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin)->studio('/admin/security', 'AdminSecurity')->assertJsonPath('props.kpis.openEvents', 0);
    }

    public function test_staff_given_the_permission_in_a_custom_role_cant_handle_admins(): void
    {
        $role = StaffRole::query()->create(['name' => 'Security desk', 'permissions' => [Permission::SECURITY]]);
        $desk = User::create(['name' => 'Desk', 'email' => 'desk@example.com', 'password' => 'Staff-pass-1234']);
        $desk->forceFill(['is_admin' => true, 'admin_role' => $role->key])->save();
        $this->actingAs($desk)->get('/admin/security/members/'.$this->anna->id)->assertOk();
        $this->get('/admin/security/members/'.$this->admin->id)->assertNotFound();
        $this->post('/admin/security/members/'.$this->admin->id.'/sign-out')->assertNotFound();
        $this->get('/admin/security/members/'.$this->admin->id.'/export')->assertNotFound();
        $locked = app(Enforcer::class)->event($this->admin, 'login', 'locked', null, null, 'Sign-in locked', [], now());
        $this->post('/admin/security/events/'.$locked->id.'/dismissed')->assertNotFound();
        $this->assertSame('open', $locked->fresh()->status);
    }

    public function test_ips_are_masked_unless_revealed_and_revealing_is_audited(): void
    {
        $this->device();
        $page = $this->actingAs($this->admin)->studio('/admin/security/members/'.$this->anna->id, 'AdminSecurityMember');
        $page->assertJsonPath('props.devices.0.ip', '81.2.69.x');
        $this->assertStringNotContainsString('81.2.69.160', $page->getContent());
        $this->studio('/admin/security/members/'.$this->anna->id.'?reveal=1', 'AdminSecurityMember')->assertJsonPath('props.devices.0.ip', '81.2.69.160');
        $this->assertTrue(AuditLog::where('action', 'security.ip_revealed')->exists());
    }

    public function test_the_member_profile_explains_which_rules_apply(): void
    {
        AccessPolicy::create(['name' => 'Everyone', 'rules' => ['max_streams' => 2], 'actions' => []]);
        AccessPolicy::create(['name' => 'Anna', 'scope' => 'member', 'scope_id' => $this->anna->id, 'rules' => ['max_streams' => 4], 'actions' => []]);
        $rules = $this->actingAs($this->admin)->studio('/admin/security/members/'.$this->anna->id, 'AdminSecurityMember')->json('props.rules.all');
        $this->assertSame([['max_streams', 4, 'Anna', 'member', 'monitor']], array_map(fn ($r) => [$r['rule'], $r['value'], $r['policy'], $r['scope'], $r['mode']], $rules));
    }

    public function test_events_are_handled_and_held_sanctions_approved_or_declined(): void
    {
        $event = app(Enforcer::class)->event($this->anna, 'sharing', 'sharing', null, null, 'Possible sharing', [], now(), 70);
        $this->actingAs($this->admin)->post('/admin/security/events/'.$event->id.'/acknowledged')->assertSessionHasNoErrors();
        $this->post('/admin/security/events/'.$event->id.'/resolved', ['note' => 'Spoke to Anna; her son.']);
        $this->assertSame(['resolved', 'Spoke to Anna; her son.', $this->admin->id], [$event->fresh()->status, $event->fresh()->note, $event->fresh()->handled_by]);

        $held = EnforcementAction::create(['user_id' => $this->anna->id, 'action' => 'suspend', 'status' => 'awaiting', 'security_event_id' => $event->id]);
        $declined = EnforcementAction::create(['user_id' => $this->anna->id, 'action' => 'revoke', 'status' => 'awaiting']);
        $this->post('/admin/security/actions/'.$declined->id.'/decline');
        $this->assertSame('declined', $declined->fresh()->status);
        $this->assertNull($this->anna->fresh()->disabled_at);
        $this->post('/admin/security/actions/'.$held->id.'/approve');
        $this->assertSame('approved', $held->fresh()->status);
        $this->assertNotNull($this->anna->fresh()->disabled_at);
        $this->assertSame($this->admin->id, EnforcementAction::where('action', 'suspend')->where('status', 'done')->sole()->decided_by);
    }

    public function test_an_admin_suspends_for_hours_and_reactivates_by_hand(): void
    {
        $this->actingAs($this->admin)->post('/admin/security/members/'.$this->anna->id.'/sanction', ['action' => 'suspend', 'hours' => 6, 'reason' => 'Shared the account'])->assertSessionHasNoErrors();
        $suspension = EnforcementAction::where('action', 'suspend')->sole();
        $this->assertSame('done', $suspension->status);
        $this->assertEqualsWithDelta(now()->addHours(6)->getTimestamp(), $suspension->until->getTimestamp(), 5);
        $this->assertNotNull($this->anna->fresh()->disabled_at);

        $this->post('/admin/security/members/'.$this->anna->id.'/sanction', ['action' => 'reactivate']);
        $this->assertNull($this->anna->fresh()->disabled_at);
        $this->assertNotNull($suspension->fresh()->reverted_at);
        $this->post('/admin/security/members/'.$this->admin->id.'/sanction', ['action' => 'suspend'])->assertStatus(422);
    }

    public function test_devices_are_trusted_blocked_and_sessions_ended(): void
    {
        $device = $this->device();
        $this->actingAs($this->admin)->post('/admin/security/devices/'.$device->id.'/block');
        $this->assertTrue($device->fresh()->blocked);
        $this->post('/admin/security/devices/'.$device->id.'/trust');
        $this->assertSame([true, false], [$device->fresh()->trusted, $device->fresh()->blocked]);

        DB::table('sessions')->insert([['id' => 'a1', 'user_id' => $this->anna->id, 'payload' => '', 'last_activity' => now()->getTimestamp(), 'ip_address' => '81.2.69.160', 'user_agent' => 'Firefox'],
            ['id' => 'a2', 'user_id' => $this->anna->id, 'payload' => '', 'last_activity' => now()->getTimestamp(), 'ip_address' => '81.2.69.161', 'user_agent' => 'Safari']]);
        $this->post('/admin/security/members/'.$this->anna->id.'/session', ['id' => hash('sha256', 'a1')]);
        $this->assertSame(['a2'], DB::table('sessions')->where('user_id', $this->anna->id)->pluck('id')->all());
        $this->post('/admin/security/members/'.$this->anna->id.'/sign-out');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->anna->id)->count());
    }

    public function test_missing_or_foreign_session_is_not_reported_as_ended(): void
    {
        DB::table('sessions')->insert(['id' => 'foreign-session', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $this->actingAs($this->admin)->post('/admin/security/members/'.$this->anna->id.'/session', ['id' => hash('sha256', 'foreign-session')])->assertSessionHasErrors('id');
        $this->assertDatabaseHas('sessions', ['id' => 'foreign-session', 'user_id' => $this->admin->id]);
        $this->assertFalse(AuditLog::where('action', 'security.session_ended')->exists());
    }

    public function test_suspension_kpi_counts_members_not_repeated_actions(): void
    {
        $this->anna->forceFill(['disabled_at' => now()])->save();
        foreach (range(1, 2) as $i) {
            EnforcementAction::create(['user_id' => $this->anna->id, 'action' => 'suspend', 'status' => 'done', 'until' => now()->addHours($i)]);
        }
        $this->actingAs($this->admin)->studio('/admin/security', 'AdminSecurity')->assertJsonPath('props.kpis.suspended', 1);
    }

    public function test_personal_data_is_exported_and_security_data_forgotten(): void
    {
        $this->device();
        PlaySession::create(['media_server_id' => $this->jf->id, 'user_id' => $this->anna->id, 'source' => 'live', 'session_key' => 'x', 'title' => 'Arrival', 'ip' => '81.2.69.160', 'started_at' => now(), 'last_seen_at' => now()]);
        app(Enforcer::class)->event($this->anna, 'violation', 'max_streams', null, null, 'Too many', [], now());

        $json = $this->actingAs($this->admin)->get('/admin/security/members/'.$this->anna->id.'/export')->assertOk()->json();
        $this->assertSame(['Living room', '81.2.69.160', 'Arrival'], [$json['media_devices'][0]['name'], $json['plays'][0]['ip'], $json['plays'][0]['title']]);
        $this->assertArrayHasKey('security_events', $json);

        $this->post('/admin/security/members/'.$this->anna->id.'/forget');
        $this->assertSame([0, 0, null], [MemberDevice::count(), SecurityEvent::count(), PlaySession::sole()->ip]);
        $this->assertSame('Arrival', PlaySession::sole()->title, 'the watch history itself stays');
    }

    public function test_new_policies_always_start_by_watching_and_are_validated(): void
    {
        $body = ['name' => 'Two streams', 'enabled' => true, 'mode' => 'enforce', 'dry_run' => false, 'scope' => 'global', 'priority' => 0, 'rules' => ['max_streams' => 2],
            'actions' => AccessPolicy::defaultActions()];
        $this->actingAs($this->admin)->post('/admin/security/policies', $body)->assertSessionHasNoErrors();
        $policy = AccessPolicy::sole();
        $this->assertSame('monitor', $policy->mode, 'enforce must be chosen in a later edit');

        $this->put('/admin/security/policies/'.$policy->id, ['mode' => 'enforce'] + $body)->assertSessionHasNoErrors();
        $this->assertSame('enforce', $policy->fresh()->mode);
        $this->post('/admin/security/policies/'.$policy->id.'/toggle');
        $this->assertFalse($policy->fresh()->enabled);

        $this->post('/admin/security/policies', ['rules' => []] + $body)->assertSessionHasErrors('rules');
        $this->post('/admin/security/policies', ['scope' => 'member', 'scope_id' => $this->admin->id] + $body)->assertSessionHasErrors('rules');
        $this->post('/admin/security/policies', ['actions' => ['ladder' => [['at' => 1, 'do' => ['launch_missiles']]]] + AccessPolicy::defaultActions()] + $body)->assertSessionHasErrors('actions.ladder.0.do.0');
    }

    public function test_members_see_and_manage_their_own_devices_and_sign_ins(): void
    {
        $mine = $this->device();
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $his = $this->device(['user_id' => $bob->id]);
        $this->actingAs($this->anna)->studio('/my-security', 'MemberSecurity')->assertJsonPath('props.devices.0.ip', '81.2.69.160')->assertJsonCount(1, 'props.devices');

        $this->post('/my-security/devices/'.$his->id.'/report')->assertNotFound();
        $this->post('/my-security/devices/'.$mine->id.'/report')->assertSessionHasNoErrors();
        $this->assertSame(['device', 'reported_device'], [SecurityEvent::sole()->type, SecurityEvent::sole()->rule]);
        $this->assertSame('Living room', $this->get('/my-security/export')->assertOk()->json('media_devices.0.name'));
        $this->assertContains($this->post('/admin/security/devices/'.$mine->id.'/trust')->status(), [302, 403]); // members can't trust their own devices
        $this->assertFalse($mine->fresh()->trusted);
    }

    public function test_a_sign_in_lock_becomes_a_security_event(): void
    {
        foreach (range(1, LoginGuard::MAX_FAILURES) as $i) {
            LoginGuard::failed('anna@example.com', $this->anna);
        }
        $this->assertSame(['login', 'locked'], [SecurityEvent::sole()->type, SecurityEvent::sole()->rule]);
    }
}
