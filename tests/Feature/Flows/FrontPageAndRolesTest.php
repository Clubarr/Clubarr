<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Jobs\SendAdminAlert;
use App\Jobs\SendAnnouncement;
use App\Models\AccessRequest;
use App\Models\Announcement;
use App\Models\Invitation;
use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Services\Applications;
use App\Services\Audit;
use App\Services\InvitationMaker;
use App\Services\MemberExport;
use App\Services\MemberInvites;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class FrontPageAndRolesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'site_name' => 'Waffles']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
    }

    private function member(string $name = 'Anna'): User
    {
        $user = User::create(['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'Member-pass-1']);
        ServerAccount::create(['user_id' => $user->id, 'media_server_id' => $this->server->id, 'remote_id' => 'r'.$user->id, 'remote_username' => strtolower($name), 'status' => AccountStatus::Active]);

        return $user;
    }

    public function test_the_front_page_is_off_by_default_and_shows_only_what_is_chosen(): void
    {
        $this->get('/')->assertRedirect();

        app(SiteSettings::class)->set(['landing_enabled' => '1', 'landing_text' => '<script>x</script> Hi friends', 'apply_enabled' => '1']);
        $this->get('/')->assertOk()->assertSee('Waffles')->assertSee('Sign in')->assertSee('Apply to join')
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>x', false)
            ->assertSee('Home')->assertSee('Online');

        app(SiteSettings::class)->set(['landing_status' => '0', 'apply_enabled' => '0']);
        $this->get('/')->assertOk()->assertDontSee('Online')->assertDontSee('Apply to join');

        // Signed in: straight on, not the front page.
        $this->actingAs($this->member());
        $this->get('/')->assertDontSee('Hi friends');
    }

    public function test_empty_public_hero_has_a_safe_default_intro_but_custom_text_wins(): void
    {
        app(SiteSettings::class)->set(['landing_enabled' => '1', 'landing_status' => '0', 'apply_enabled' => '0']);
        $this->get('/')->assertOk()->assertSee('Your account, access and club in one place.')
            ->assertSee('hero-showcase', false)->assertDontSee('Apply to join');

        app(SiteSettings::class)->set(['landing_text' => 'Our custom introduction']);
        $this->get('/')->assertOk()->assertSee('Our custom introduction')
            ->assertDontSee('Your account, access and club in one place.');
    }

    public function test_the_status_says_maintenance_and_down_alerts_wait_meanwhile(): void
    {
        Queue::fake();
        app(SiteSettings::class)->set(['landing_enabled' => '1', 'alerts_webhook_url' => 'https://discord.com/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz_-123']);
        Maintenance::create(['media_server_id' => $this->server->id, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);

        $this->get('/')->assertSee('Maintenance');
        Audit::log('server.down', $this->server, ['error' => 'x']);
        Queue::assertNotPushed(SendAdminAlert::class);
    }

    public function test_front_page_and_applications_open_on_their_own_schedules(): void
    {
        $this->travelTo(now()->startOfHour());
        app(SiteSettings::class)->set([
            'landing_enabled' => '1', 'landing_text' => 'Public club details', 'apply_enabled' => '1',
            'landing_opens_at' => now()->addHour()->toIso8601String(),
            'apply_opens_at' => now()->addHours(2)->toIso8601String(),
        ]);
        $this->get('/')->assertOk()->assertSee('Site opens')->assertSee('Applications open')
            ->assertSee('Applications not open yet')->assertDontSee('Public club details')->assertDontSee('Apply to join');
        $this->get('/apply')->assertRedirect(url('/').'#opening-times');
        $payload = ['name' => 'Sam', 'email' => 'sam@example.com'];
        $this->post('/apply', $payload)->assertNotFound();
        $this->assertDatabaseCount('access_requests', 0);

        $this->travel(1)->hours();
        $this->get('/')->assertOk()->assertSee('Public club details')->assertDontSee('Site opens')->assertDontSee('Apply to join');
        $this->travel(1)->hours();
        $this->get('/')->assertOk()->assertSee('Apply to join')->assertDontSee('Applications not open yet');
        $this->get('/apply')->assertOk();
        $this->post('/apply', $payload)->assertRedirect('/apply');
        $this->assertDatabaseCount('access_requests', 1);
    }

    public function test_planning_maintenance_tells_the_members(): void
    {
        Queue::fake();
        $this->actingAs($this->admin);
        $this->post('/admin/maintenances', [
            'media_server_id' => $this->server->id, 'starts_at' => now()->addDay()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->addHours(2)->format('Y-m-d\TH:i'),
            'note' => 'New disks', 'tell' => true,
        ])->assertRedirect('/admin/maintenances');

        $maintenance = Maintenance::sole();
        $this->assertSame([$this->admin->id, true], [$maintenance->created_by, $maintenance->told]);
        $announcement = Announcement::sole();
        $this->assertTrue($announcement->as_banner && $announcement->by_mail);
        $this->assertStringContainsString('New disks', $announcement->body);
        Queue::assertPushed(SendAnnouncement::class);
    }

    public function test_applications_ask_the_admins_questions(): void
    {
        app(SiteSettings::class)->set(['apply_enabled' => '1', 'apply_questions' => "Who do you know here?\n\nWhat do you watch on?"]);
        $this->post('/apply', ['name' => 'Sam', 'email' => 'sam@example.com', 'answers' => ['Anna']])
            ->assertSessionHasErrors(['answers.1']);
        $this->post('/apply', ['name' => 'Sam', 'email' => 'sam@example.com', 'answers' => ['Anna', 'A TV']])
            ->assertRedirect('/apply');

        $this->assertSame([['q' => 'Who do you know here?', 'a' => 'Anna'], ['q' => 'What do you watch on?', 'a' => 'A TV']], AccessRequest::sole()->answers);
    }

    public function test_a_moderator_handles_members_but_not_settings_servers_or_admins(): void
    {
        $member = $this->member();
        $mod = new User(['name' => 'Mod', 'email' => 'mod@example.com', 'password' => 'Mod-pass-12345']);
        $mod->is_admin = true;
        $mod->admin_role = AdminRole::MODERATOR;
        $mod->save();
        $this->actingAs($mod);

        foreach (['/admin/settings', '/admin/integrations', '/admin/alerts', '/admin/api-keys', '/admin/media-servers', '/admin/member-groups', '/admin/audit-logs', '/admin/maintenances', '/admin/users/create'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->get('/admin/users')->assertOk()->assertSee('Anna')->assertDontSee('admin@example.com')->assertDontSee('Export CSV');
        $this->get('/admin/users/'.$member->id.'/edit')->assertRedirect('/admin/users/'.$member->id.'/account');
        $this->get('/admin/users/'.$this->admin->id.'/edit')->assertNotFound();
        $this->get('/admin/invitations')->assertOk();
    }

    public function test_member_invitations_wait_for_approval_when_asked(): void
    {
        Notification::fake();
        [$template] = app(InvitationMaker::class)->create(['label' => 'Friends'], [$this->server->id => ['library_ids' => null]], $this->admin, template: true);
        app(SiteSettings::class)->set(['member_invites_per_month' => '2', 'member_invite_template_id' => (string) $template->id, 'member_invites_approval' => '1', 'mail_enabled' => '1']);
        $anna = $this->member();

        $pendingAtCreation = false;
        Invitation::created(function (Invitation $created) use (&$pendingAtCreation): void {
            if ($created->by_member) {
                $pendingAtCreation = $created->awaiting_approval;
            }
        });
        [$invitation, $code] = app(MemberInvites::class)->invite($anna, 'friend@example.com', null);
        $this->assertTrue($pendingAtCreation);
        $this->assertNotNull($invitation->fresh()->problem());
        $this->assertNull(Invitation::findByCode($code)?->usable()->first());
        Notification::assertNothingSentTo(Notification::route('mail', 'friend@example.com'));
        $this->assertStringNotContainsString('friend@example.com', (string) DB::table('invitations')->where('id', $invitation->id)->value('pending_email'));

        $stale = $invitation->fresh();
        app(MemberInvites::class)->approve($invitation->fresh());
        app(MemberInvites::class)->approve($stale);
        app(MemberInvites::class)->decline($stale);
        $this->assertNull($invitation->fresh()->problem());
        Notification::assertSentOnDemandTimes(InvitationLink::class, 1);
        Notification::assertSentOnDemand(InvitationLink::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'friend@example.com');
        $this->assertNull($invitation->fresh()->pending_code);

        [$second] = app(MemberInvites::class)->invite($anna, null, null);
        app(MemberInvites::class)->decline($second->fresh());
        $this->assertNotNull($second->fresh()->revoked_at);
    }

    public function test_the_member_export_is_csv_without_formulas(): void
    {
        $this->member('Anna');
        User::create(['name' => '=HYPERLINK("x")', 'email' => 'bad@example.com', 'password' => 'Member-pass-1']);
        $csv = stream_get_contents(app(MemberExport::class)->stream());

        $this->assertStringContainsString('anna@example.com', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('admin@example.com', $csv);
        $this->assertStringNotContainsString('Member-pass', $csv);
    }

    public function test_applicants_choose_a_package_and_may_leave_out_servers(): void
    {
        Notification::fake();
        $second = MediaServer::create(['type' => ServerType::Emby, 'name' => 'Second', 'url' => 'http://emby.local', 'api_key' => 'k']);
        $maker = app(InvitationMaker::class);
        [$films] = $maker->create(['label' => 'Films'], [$this->server->id => ['library_ids' => null]], $this->admin, template: true);
        [$all] = $maker->create(['label' => 'All', 'access_days' => 30], [$this->server->id => ['library_ids' => null], $second->id => ['library_ids' => null]], $this->admin, template: true);
        app(SiteSettings::class)->set(['apply_enabled' => '1', 'apply_packages' => json_encode([
            ['label' => 'Films only', 'description' => 'Just films', 'template_id' => $films->id],
            ['label' => 'Everything', 'description' => 'Both servers', 'template_id' => $all->id],
        ])]);

        $this->studio('/apply', 'PublicRegistration')->assertJsonPath('props.packages.0.label', 'Films only')->assertJsonPath('props.packages.1.label', 'Everything');
        $this->post('/apply', ['name' => 'Sam', 'email' => 'sam@example.com', 'package' => 1, 'servers' => [$second->id]])
            ->assertRedirect('/apply');
        $request = AccessRequest::sole();
        $this->assertSame(['Everything', $all->id, [$second->id]], [$request->package, $request->template_id, $request->server_ids]);

        $this->actingAs($this->admin);
        app(Applications::class)->approve($request, $all);
        $made = Invitation::where('is_template', false)->sole();
        $this->assertSame([[$second->id], 30], [$made->mediaServers->pluck('id')->all(), $made->access_days]);
    }

    public function test_stale_application_decisions_cannot_make_another_link_or_overwrite_approval(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        [$template] = app(InvitationMaker::class)->create(['label' => 'Friends'], [$this->server->id => ['library_ids' => null]], $this->admin, template: true);
        $application = AccessRequest::create(['name' => 'Sam', 'email' => 'sam@example.com']);
        $staleApproval = $application->fresh();
        $staleDecline = $application->fresh();
        $service = app(Applications::class);
        $service->approve($application, $template);
        try {
            $service->approve($staleApproval, $template);
            $this->fail('Stale approval should be refused.');
        } catch (RuntimeException) {
            $this->assertSame(1, Invitation::query()->where('is_template', false)->count());
        }
        try {
            $service->decline($staleDecline, null);
            $this->fail('Stale decline should be refused.');
        } catch (RuntimeException) {
            $this->assertSame('approved', $application->fresh()->status);
            $this->assertNotNull($application->fresh()->invitation_id);
        }
    }

    public function test_failed_approval_transaction_does_not_leave_an_extra_invitation(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        [$template] = app(InvitationMaker::class)->create(['label' => 'Friends'], [$this->server->id => ['library_ids' => null]], $this->admin, template: true);
        $application = AccessRequest::create(['name' => 'Sam', 'email' => 'sam@example.com']);
        AccessRequest::updating(function (AccessRequest $request): void {
            if ($request->status === 'approved') {
                throw new RuntimeException('Simulated database write failure');
            }
        });
        try {
            app(Applications::class)->approve($application, $template);
            $this->fail('Approval should fail.');
        } catch (RuntimeException) {
            $this->assertSame('pending', $application->fresh()->status);
            $this->assertSame(0, Invitation::query()->where('is_template', false)->count());
            Notification::assertNothingSent();
        }
    }

    public function test_public_applicants_choose_servers_without_an_application_package(): void
    {
        Notification::fake();
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        $hidden = MediaServer::create(['type' => ServerType::Emby, 'name' => 'Hidden', 'url' => 'http://emby.local', 'api_key' => 'k', 'is_enabled' => false]);
        app(SiteSettings::class)->set(['apply_enabled' => '1']);

        $this->studio('/apply', 'PublicRegistration')->assertJsonCount(2, 'props.servers')->assertJsonPath('props.packages', []);
        $details = ['name' => 'Sam', 'email' => 'sam@example.com'];
        $this->post('/apply', $details)->assertSessionHasErrors('servers');
        $this->post('/apply', $details + ['servers' => [$hidden->id]])->assertSessionHasErrors('servers.0');
        $this->post('/apply', $details + ['servers' => [$silo->id]])->assertRedirect('/apply');

        $this->actingAs($this->admin);
        $application = AccessRequest::sole();
        $this->assertSame([$silo->id], $application->server_ids);
        $this->studio('/admin/access-requests', 'AdminAdmissions')->assertJsonPath('props.records.data.0.servers', ['Silo']);
        [$template] = app(InvitationMaker::class)->create(['label' => 'Both'], [
            $silo->id => ['library_ids' => null], $this->server->id => ['library_ids' => null],
        ], $this->admin, template: true);
        app(Applications::class)->approve($application, $template);
        $this->assertSame([$silo->id], $application->fresh()->invitation->mediaServers->modelKeys());
    }
}
