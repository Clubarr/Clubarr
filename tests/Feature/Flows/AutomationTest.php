<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\AccessRequest;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Notifications\MemberNote;
use App\Services\AccessManager;
use App\Services\InactivityActivity;
use App\Services\InvitationMaker;
use App\Services\MemberAdmin;
use App\Services\ServerSync;
use App\Services\SiteSettings;
use App\Services\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        Http::fake(['jf.local/Users/*' => Http::response(['Id' => 'x', 'Policy' => ['IsAdministrator' => false]]), 'jf.local/Users/*/Policy' => Http::response(null, 204)]);
    }

    private function member(string $name, array $attributes = []): User
    {
        $user = User::create(['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'x']);
        $user->forceFill($attributes)->save();
        ServerAccount::create(['user_id' => $user->id, 'media_server_id' => $this->server->id, 'remote_id' => strtolower($name), 'remote_username' => strtolower($name), 'status' => AccountStatus::Active]);

        return $user;
    }

    public function test_inactive_members_are_warned_then_paused_and_watching_resets_it(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['inactive_days' => '30']);
        $idle = $this->member('Idle', ['last_seen_at' => now()->subDays(40), 'created_at' => now()->subDays(90)]);
        $busy = $this->member('Busy', ['last_seen_at' => now()->subDay(), 'created_at' => now()->subDays(90)]);
        $returning = $this->member('Returning', ['last_seen_at' => now()->subDays(40), 'created_at' => now()->subDays(90)]);
        $unverified = $this->member('Unverified', ['created_at' => now()->subDays(90), 'inactive_warned_at' => now()->subDays(10)]);
        Http::fake(['jf.local/Users' => Http::response([
            ['Id' => 'idle', 'Name' => 'idle'], ['Id' => 'returning', 'Name' => 'returning'],
        ])]);

        Artisan::call('clubarr:housekeeping');
        Notification::assertSentTo($idle, MemberNote::class);
        $this->assertNull($idle->fresh()->disabled_at);
        Notification::assertNotSentTo($busy, MemberNote::class);

        $this->server->update(['capacity' => 4]);
        [$waitlistInvite] = app(InvitationMaker::class)->create(['label' => 'Waiting list'], [
            $this->server->id => ['library_ids' => null],
        ], $this->admin);
        app(SiteSettings::class)->set(['waitlist_template_id' => (string) $waitlistInvite->id]);
        $waiting = app(Waitlist::class)->join('Guest', 'guest@example.com');
        $this->assertSame(0, app(Waitlist::class)->tick());

        $this->travel(7)->days();
        $this->actingAs($returning)->get('/my-access')->assertOk();
        $this->assertNotNull($returning->fresh()->last_portal_activity_at);
        Artisan::call('clubarr:housekeeping');
        $this->assertNotNull($idle->fresh()->disabled_at);
        $this->assertNotNull($idle->fresh()->inactive_paused_at);
        $this->assertNull($busy->fresh()->disabled_at);
        $this->assertNull($returning->fresh()->disabled_at);
        $this->assertNull($returning->fresh()->inactive_warned_at);
        $this->assertNull($unverified->fresh()->disabled_at);
        $this->assertSame(3, $this->server->seatsTaken());
        $this->assertSame(1, app(Waitlist::class)->tick());
        $this->assertSame('invited', $waiting->fresh()->status);
    }

    public function test_server_users_are_deleted_the_set_days_after_access_ended_and_the_account_stays(): void
    {
        app(SiteSettings::class)->set(['cleanup_days' => '14']);
        $old = $this->member('Old', ['access_expires_at' => now()->subDays(20)]);
        $recent = $this->member('Recent', ['access_expires_at' => now()->subDays(3)]);

        Artisan::call('clubarr:housekeeping');

        $this->assertFalse($old->serverAccounts()->exists());
        $this->assertNotNull($old->fresh());
        $this->assertTrue($recent->serverAccounts()->exists());
    }

    public function test_preview_grace_and_approval_can_pause_one_server_without_removing_other_access(): void
    {
        Notification::fake();
        $settings = app(SiteSettings::class);
        $settings->set(['inactive_days' => '30', 'inactivity_scope' => 'server', 'inactivity_mode' => 'preview']);
        $member = $this->member('Viewer', ['created_at' => now()->subDays(90)]);
        $first = $member->serverAccounts()->sole();
        $first->forceFill(['created_at' => now()->subDays(90), 'inactive_warned_at' => now()->subDays(12)])->save();
        $elsewhere = MediaServer::create(['type' => ServerType::Emby, 'name' => 'Other', 'url' => 'http://emby.local', 'api_key' => 'k']);
        $other = $member->serverAccounts()->create(['media_server_id' => $elsewhere->id, 'status' => AccountStatus::Active, 'remote_id' => 'viewer']);
        Http::fake(['jf.local/Users' => Http::response([['Id' => 'viewer', 'Name' => 'viewer']])]);

        $this->actingAs($this->admin);
        $url = '/admin/automation';
        $this->studio($url.'?preview=1', 'AdminAccessAutomation')->assertJsonPath('props.decisions.0.state', 'pause');
        Artisan::call('clubarr:housekeeping');
        $this->assertSame(AccountStatus::Active, $first->fresh()->status);
        $settings->set(['inactivity_mode' => 'approval']);
        Artisan::call('clubarr:housekeeping');
        $this->assertSame(AccountStatus::Active, $first->fresh()->status);

        $grace = $url.'/members/'.$member->id.'/grace';
        $pause = $url.'/members/'.$member->id.'/pause';
        $this->from($url)->post($grace, ['account' => $first->id, 'days' => 14])->assertRedirect($url);
        $this->studio($url.'?preview=1', 'AdminAccessAutomation')->assertJsonPath('props.decisions.0.state', 'protected');
        $this->from($url)->post($pause, ['account' => $first->id])->assertRedirect($url);
        $this->assertSame(AccountStatus::Active, $first->fresh()->status);
        $first->refresh()->forceFill(['inactivity_grace_until' => null, 'inactive_warned_at' => now()->subDays(12)])->save();
        $this->server->forceFill(['last_error' => 'Offline'])->save();
        $this->studio($url.'?preview=1', 'AdminAccessAutomation')->assertJsonPath('props.decisions.0.state', 'unverified');
        $this->server->forceFill(['last_error' => null])->save();

        $this->from($url)->post($pause, ['account' => $first->id])->assertRedirect($url);
        $this->assertSame(AccountStatus::Disabled, $first->fresh()->status);
        $this->assertSame(AccountStatus::Active, $other->fresh()->status);
        $this->assertNull($member->fresh()->disabled_at);
    }

    public function test_an_active_jellyfin_stream_counts_in_playback_only_mode(): void
    {
        $member = $this->member('Viewer');
        Http::fake([
            'jf.local/Users' => Http::response([['Id' => 'viewer', 'Name' => 'viewer']]),
            'jf.local/Sessions' => Http::response([['UserId' => 'viewer', 'NowPlayingItem' => ['Id' => 'movie']]]),
        ]);
        $member->load(['serverAccounts.mediaServer', 'extraUsers.mediaServer']);

        $this->assertEqualsWithDelta(now()->timestamp, app(InactivityActivity::class)->latest(
            $member, now()->subDays(30)->timestamp, $this->server->id, 'playback'
        ), 2);
    }

    public function test_suspension_applies_across_servers_and_preserves_a_paused_plex_link(): void
    {
        $member = $this->member('Viewer');
        $plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Plex', 'url' => 'http://plex.local', 'api_key' => 'k', 'settings' => ['machine_id' => 'home']]);
        $plexAccount = $member->serverAccounts()->create(['media_server_id' => $plex->id, 'remote_id' => '42', 'remote_username' => 'viewer', 'status' => AccountStatus::Active]);
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        $claim = $member->serverAccounts()->create(['media_server_id' => $silo->id, 'claim_id' => '7', 'status' => AccountStatus::Pending]);
        Http::fake([
            'clients.plex.tv/api/v2/shared_servers/owned/accepted' => Http::sequence()
                ->push([['id' => 3, 'invitedId' => 42, 'machineIdentifier' => 'home']])
                ->push([['id' => 4, 'invitedId' => 43, 'machineIdentifier' => 'home']]),
            'clients.plex.tv/api/v2/shared_servers/3' => Http::response(null, 204),
            'silo.local/api/v2/admin/invitations*' => Http::response(['items' => [['id' => 7, 'status' => 'accepted', 'accepted_user_id' => 'new-user']]]),
            'silo.local/api/v2/admin/users/new-user' => Http::response(['id' => 'new-user', 'username' => 'viewer', 'role' => 'user', 'enabled' => true], 200, ['ETag' => '1']),
        ]);

        $this->assertSame([], app(MemberAdmin::class)->disable($member));
        $this->assertSame(0, $this->server->seatsTaken());
        $this->assertSame(0, $plex->seatsTaken());
        $this->assertSame(0, app(ServerSync::class)->syncUsers($plex)['missing']);
        $this->assertSame(AccountStatus::Disabled, $plexAccount->fresh()->status);
        app(AccessManager::class)->refreshPending($claim);
        $this->assertSame(AccountStatus::Disabled, $claim->fresh()->status);
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_contains($request->url(), '/admin/users/new-user') && $request['enabled'] === false);
    }

    public function test_apply_to_join_then_an_admin_invites_from_a_template(): void
    {
        Notification::fake();
        [$template] = app(InvitationMaker::class)->create(['label' => 'Friends', 'access_days' => 30], [$this->server->id => ['library_ids' => null]], $this->admin, template: true);
        $this->get('/apply')->assertNotFound(); // closed by default

        app(SiteSettings::class)->set(['apply_enabled' => '1', 'apply_template_id' => (string) $template->id]);
        $this->post('/apply', ['name' => 'Cleo', 'email' => 'Cleo@Example.com', 'message' => 'Friend of Anna'])->assertRedirect('/apply');
        $this->post('/apply', ['name' => 'Bot', 'email' => 'bot@example.com', 'website' => 'spam'])->assertRedirect('/apply');
        $this->assertSame(['cleo@example.com'], AccessRequest::pluck('email')->all());

        $this->actingAs($this->admin);
        $application = AccessRequest::sole();
        $url = '/admin/access-requests';
        $ticket = $application->ticket()->sole();
        $this->studio('/admin/tickets/'.$ticket->id, 'AdminTicket')->assertJsonPath('props.ticket.personUrl', url($url.'?application_id='.$application->id));
        $this->studio($url, 'AdminAdmissions')->assertJsonPath('props.records.data.0.message', 'Friend of Anna')
            ->assertJsonPath('props.records.data.0.ticketUrl', url('/admin/tickets/'.$ticket->id));
        $decision = ['decision' => 'approve', 'template' => $template->id];
        $this->from($url)->post($url.'/'.$application->id, $decision)->assertRedirect($url)->assertSessionHas('inertia.flash_data.admissionInvitation');
        $this->from($url)->post($url.'/'.$application->id, $decision)->assertRedirect($url);

        $invitation = Invitation::where('is_template', false)->sole();
        $this->assertSame([1, 30], [$invitation->max_uses, $invitation->access_days]);
        Notification::assertSentOnDemand(InvitationLink::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'cleo@example.com');
    }

    public function test_an_approved_application_can_retry_delivery_without_making_a_second_link(): void
    {
        [$template] = app(InvitationMaker::class)->create(['label' => 'Friends'], [$this->server->id => ['library_ids' => null]], $this->admin, template: true);
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        Notification::shouldReceive('send')->once()
            ->andThrow(new TransportException('SMTP unavailable'));
        $application = AccessRequest::create(['name' => 'Cleo', 'email' => 'cleo@example.com']);
        $url = '/admin/access-requests';
        $action = $url.'/'.$application->id;
        $this->actingAs($this->admin)->from($url)->post($action, ['decision' => 'approve', 'template' => $template->id])->assertRedirect($url);
        $invitation = $application->fresh()->invitation;
        $this->assertNull($invitation->sent_at);
        $this->studio($url, 'AdminAdmissions')->assertJsonPath('props.records.data.0.emailPending', true);
        Notification::fake();
        $this->studio($url, 'AdminAdmissions')->assertJsonPath('props.records.data.0.retryEmail', true);
        $this->post($action, ['decision' => 'retry-email'])->assertRedirect($url);
        $this->post($action, ['decision' => 'retry-email'])->assertRedirect($url);
        $this->assertNotNull($invitation->fresh()->sent_at);
        $this->assertSame($invitation->id, $application->fresh()->invitation_id);
        $this->assertSame(1, Invitation::where('is_template', false)->count());
        Notification::assertSentOnDemandTimes(InvitationLink::class, 1);
    }

    public function test_old_data_is_removed_as_set_but_templates_and_used_invitations_stay(): void
    {
        $maker = app(InvitationMaker::class);
        [$template] = $maker->create(['label' => 'T'], [$this->server->id => ['library_ids' => null]], $this->admin, template: true);
        [$old] = $maker->create(['label' => 'Old', 'expires_at' => now()->subDays(100)], [$this->server->id => ['library_ids' => null]], $this->admin);
        [$recent] = $maker->create(['label' => 'Recent', 'expires_at' => now()->subDays(5)], [$this->server->id => ['library_ids' => null]], $this->admin);
        [$waitlist] = $maker->create(['label' => 'Waitlist', 'expires_at' => now()->subDays(100)], [$this->server->id => ['library_ids' => null]], $this->admin);
        app(SiteSettings::class)->set(['waitlist_template_id' => (string) $waitlist->id]);
        AuditLog::query()->update(['created_at' => now()->subDays(400)]);
        $decided = AccessRequest::create(['name' => 'Sam', 'email' => 'sam@example.com']);
        $decided->forceFill(['status' => 'declined', 'decided_at' => now()->subDays(200)])->save();
        $pending = AccessRequest::create(['name' => 'Kim', 'email' => 'kim@example.com']);

        Artisan::call('clubarr:housekeeping');

        $this->assertSame([$template->id, $recent->id, $waitlist->id], Invitation::orderBy('id')->pluck('id')->all());
        $this->assertNull(AccessRequest::find($decided->id));
        $this->assertNotNull(AccessRequest::find($pending->id));
        $this->assertSame(['data.cleaned'], AuditLog::pluck('action')->unique()->values()->all());

        // 0 keeps everything.
        app(SiteSettings::class)->set(['retention_invitations_days' => '0']);
        Invitation::whereKey($recent->id)->update(['expires_at' => now()->subDays(1000)]);
        Artisan::call('clubarr:housekeeping');
        $this->assertNotNull(Invitation::find($recent->id));
    }
}
