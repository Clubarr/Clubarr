<?php

namespace Tests\Feature\Invitations;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\ApiKey;
use App\Models\Invitation;
use App\Models\InvitationProgress as Progress;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\MemberNote;
use App\Services\Audit;
use App\Services\Checks;
use App\Services\InvitationProgress;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MediaServer $jellyfin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->jellyfin = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
    }

    /** @return array{0: Invitation, 1: string} */
    private function invitation(?MediaServer $server = null): array
    {
        $invitation = new Invitation(['max_uses' => 5]);
        $code = $invitation->assignCode();
        $invitation->save();
        $invitation->mediaServers()->attach(($server ?? $this->jellyfin)->id);

        return [$invitation, $code];
    }

    private function fakeJellyfin(): void
    {
        Http::fake([
            'jf.local/Users/New' => Http::response(['Id' => 'new1', 'Name' => 'anna']),
            'jf.local/Users/new1' => Http::response(['Id' => 'new1', 'Policy' => []]),
            'jf.local/Users/new1/Policy' => Http::response(null, 204),
            'jf.local/Users' => Http::response([['Id' => 'new1', 'Name' => 'anna', 'Policy' => []]]),
        ]);
    }

    public function test_a_signed_in_admin_is_asked_first_and_can_join_as_someone_new(): void
    {
        $this->fakeJellyfin();
        [$invitation, $code] = $this->invitation();
        $this->actingAs($this->admin)->flushSession();

        $here = '/join/'.$code;
        $this->studio($here, 'Join')->assertJsonPath('props.invitation.confirmOwn', true);
        $this->post($here)->assertForbidden();
        $this->assertSame(0, $invitation->fresh()->uses);
        $this->post($here.'/sign-out')->assertRedirect($here);
        $this->assertGuest();

        $this->actingAs($this->admin)->flushSession();
        $this->post($here.'/own')->assertRedirect($here);
        $this->studio($here, 'Join')->assertJsonPath('props.invitation.confirmOwn', false);
        $this->post($here, ['username' => 'adminuser', 'password' => 'Admin-pass-1234', 'password_confirmation' => 'Admin-pass-1234'])->assertRedirect();
        $this->assertSame(1, $invitation->fresh()->uses);
        $row = Progress::where('invitation_id', $invitation->id)->whereNotNull('account_at')->sole();
        $this->assertTrue($row->own_account);
        $this->assertSame($this->admin->id, $row->user_id);
    }

    public function test_each_step_is_seen_and_who_used_it(): void
    {
        $this->fakeJellyfin();
        [$invitation, $code] = $this->invitation();

        $this->studio('/join/'.$code, 'Join');
        $row = Progress::sole();
        $this->assertSame(['opened', null], [app(InvitationProgress::class)->state($row)['step'], $row->user_id]);
        $this->studio('/join/'.$code, 'Join'); // the same visitor again: still one
        $this->assertSame(1, Progress::count());

        $this->post('/join/'.$code, ['name' => 'Anna', 'email' => 'anna@example.com', 'username' => 'anna', 'password' => 'Anna-pass-123', 'password_confirmation' => 'Anna-pass-123'])->assertRedirect();
        $row->refresh();
        $anna = User::where('email', 'anna@example.com')->sole();
        $this->assertSame([$anna->id, false, 'done'], [$row->user_id, $row->own_account, app(InvitationProgress::class)->state($row)['step']]);

        $this->actingAs($this->admin)->flushSession();
        $this->studio('/admin/invitations', 'Invitations')->assertJsonPath('props.invitations.data.0.usedBy.0', 'Anna');
        $this->studio('/admin/invitations/'.$invitation->id.'/details', 'AdminInvitation')
            ->assertJsonPath('props.rows.0.email', 'anna@example.com')->assertJsonPath('props.rows.0.state', 'Access active')
            ->assertJsonPath('props.rows.0.accounts.0.username', 'anna');
    }

    public function test_an_api_invitation_grants_the_selected_plex_and_silo_libraries_after_activation(): void
    {
        $plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Plex', 'url' => 'http://plex.local', 'api_key' => 'owner', 'settings' => ['machine_id' => 'p1']]);
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'owner']);
        [$template] = $this->invitation($plex);
        $template->forceFill(['is_template' => true])->save();
        Library::create(['media_server_id' => $plex->id, 'external_id' => '11', 'name' => 'Films', 'kind' => 'movie']);
        Library::create(['media_server_id' => $silo->id, 'external_id' => '22', 'name' => 'Series', 'kind' => 'show']);
        $template->mediaServers()->sync([$plex->id => ['library_ids' => '["11"]'], $silo->id => ['library_ids' => '["22"]']]);
        [, $key] = ApiKey::issue('Billing fixture', true, $this->admin);
        Notification::fake();
        $made = $this->postJson('/api/v1/invitations', ['template_id' => $template->id, 'email' => 'lea@example.com'],
            ['Authorization' => 'Bearer '.$key])->assertCreated();
        $invite = Invitation::findOrFail($made->json('id'));
        $url = (string) parse_url($made->json('link'), PHP_URL_PATH);
        $accepted = false;
        Http::preventStrayRequests()->fake([
            'plex.tv/api/servers/p1/shared_servers' => Http::response(['id' => 70, 'invitedId' => 55]),
            'clients.plex.tv/api/v2/shared_servers/owned/accepted' => function () use (&$accepted) {
                return Http::response($accepted ? [
                    ['machineIdentifier' => 'p1', 'invitedId' => 55, 'invited' => ['username' => 'lea', 'email' => 'lea@example.com']],
                ] : []);
            },
            'silo.local/api/v2/admin/invitations*' => function (Request $request) use (&$accepted) {
                return $request->method() === 'POST'
                    ? Http::response(['invitation' => ['id' => 'claim1'], 'claim_url' => 'http://silo.local/claim/lea'])
                    : Http::response(['items' => $accepted ? [['id' => 'claim1', 'status' => 'accepted', 'accepted_user_id' => 's9']] : []]);
            },
            'silo.local/api/v2/admin/users/s9' => Http::response(['id' => 's9', 'username' => 'lea']),
            'silo.local/api/v2/admin/users*' => Http::response(['items' => [['id' => 's9', 'username' => 'lea']]]),
        ]);
        $this->studio($url, 'Join');
        $this->post($url, ['name' => 'Lea', 'email' => 'lea@example.com', 'plex_account' => 'lea@example.com',
            'password' => 'Member-pass-12345', 'password_confirmation' => 'Member-pass-12345'])->assertSessionHasNoErrors()->assertRedirect();
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), 'plex.tv') && $request['shared_server']['library_section_ids'] === [11]);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), 'silo.local') && $request['library_ids'] === ['22']);
        $this->studio('/my-access', 'MemberAccess')->assertJsonPath('props.accounts.0.status', 'pending')
            ->assertJsonPath('props.accounts.1.claim', 'http://silo.local/claim/lea');
        $this->actingAs($this->admin)->flushSession();
        Audit::log('invitation.discord_sent', $invite);
        Audit::log('invitation.redeem_failed', $invite, ['reason' => 'plex_share_permission']);
        $this->studio('/admin/invitations', 'Invitations')->assertJsonPath('props.invitations.data.0.delivery.0.channel', 'Email')
            ->assertJsonPath('props.invitations.data.0.delivery.1.channel', 'Discord')
            ->assertJsonPath('props.invitations.data.0.waitingAccounts', 2);
        $this->studio('/admin/invitations/'.$invite->id.'/details', 'AdminInvitation')->assertJsonPath('props.rows.0.state', 'Waiting for activation')
            ->assertJsonPath('props.lastFailure.reason', 'Plex rejected the server credentials. Reconnect with the server owner account.');

        $accepted = true;
        $this->travel(61)->seconds();
        $lea = User::whereEmail('lea@example.com')->sole();
        $this->actingAs($lea)->flushSession();
        $this->studio('/my-access', 'MemberAccess')->assertJsonPath('props.accounts.0.status', 'active')
            ->assertJsonPath('props.accounts.1.status', 'active');
        $this->actingAs($this->admin)->flushSession();
        $this->studio('/admin/invitations/'.$invite->id.'/details', 'AdminInvitation')->assertJsonPath('props.rows.0.state', 'Access active');
        $lea->forceFill(['access_expires_at' => now()->subMinute()])->save();
        $this->studio('/admin/invitations/'.$invite->id.'/details', 'AdminInvitation')->assertJsonPath('props.rows.0.state', 'Access inactive');
    }

    public function test_pending_check_failure_is_reported_even_if_server_user_sync_succeeds(): void
    {
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        [$invitation] = $this->invitation($silo);
        $bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'Bo-pass-12345']);
        ServerAccount::create(['user_id' => $bo->id, 'media_server_id' => $silo->id, 'invitation_id' => $invitation->id, 'status' => AccountStatus::Pending, 'claim_id' => 'c1', 'claim_url' => 'https://silo.local/claim/c1']);
        Http::fake([
            'silo.local/api/v2/admin/invitations*' => Http::response('private response', 500),
            'silo.local/api/v2/admin/users*' => Http::response(['items' => []]),
            'silo.local/*' => Http::response([]),
        ]);

        $this->assertSame(['Silo'], app(InvitationProgress::class)->check($invitation));
        $this->assertSame(AccountStatus::Pending, ServerAccount::sole()->status);
    }

    public function test_consumed_invitation_does_not_count_anonymous_visits_but_keeps_pending_activation(): void
    {
        [$invitation] = $this->invitation();
        $invitation->forceFill(['max_uses' => 1, 'uses' => 1])->save();
        $member = User::factory()->create();
        $account = ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $this->jellyfin->id, 'invitation_id' => $invitation->id, 'status' => AccountStatus::Active]);
        Progress::create(['invitation_id' => $invitation->id, 'opened_at' => now()->subDays(4)]);
        $joined = Progress::create(['invitation_id' => $invitation->id, 'user_id' => $member->id, 'opened_at' => now()->subDays(3), 'account_at' => now()->subDays(3)]);

        $progress = app(InvitationProgress::class);
        $this->assertCount(0, $progress->stuck($invitation));
        $this->assertFalse($progress->stalledInvitationIds()->where('invitation_id', $invitation->id)->exists());
        $account->update(['status' => AccountStatus::Pending]);
        $this->assertSame([$joined->id], $progress->stuck($invitation)->pluck('id')->all());
        $this->jellyfin->update(['is_enabled' => false]);
        $this->assertCount(0, $progress->stuck($invitation));
    }

    public function test_stuck_people_show_under_needs_you_and_can_be_reminded_and_checked(): void
    {
        Notification::fake();
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        [$invitation] = $this->invitation($silo);
        $bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'Bo-pass-12345']);
        ServerAccount::create(['user_id' => $bo->id, 'media_server_id' => $silo->id, 'invitation_id' => $invitation->id, 'status' => AccountStatus::Pending, 'claim_id' => 'c1', 'claim_url' => 'https://silo.local/claim/c1']);
        $waiting = Progress::create(['invitation_id' => $invitation->id, 'user_id' => $bo->id, 'opened_at' => now()->subDays(3), 'account_at' => now()->subDays(3)]);
        Progress::create(['invitation_id' => $invitation->id, 'opened_at' => now()->subDays(4)]); // opened, never joined
        Progress::create(['invitation_id' => $invitation->id, 'opened_at' => now()->subHour()]); // too new to be stuck

        $state = app(InvitationProgress::class)->state($waiting);
        $this->assertSame('waiting', $state['step']);
        $this->assertStringContainsString('not finished on the server\'s page', $state['waiting'][0]);
        $this->assertSame(2, app(InvitationProgress::class)->stuck()->count());
        $this->assertTrue(collect(app(Checks::class)->all())->contains(fn ($c) => str_contains($c['title'], 'Stuck on joining: 2')));

        $this->actingAs($this->admin)->flushSession();
        $url = '/admin/invitations/'.$invitation->id;
        $this->studio('/admin/invitations?status=stuck', 'Invitations')->assertJsonPath('props.invitations.data.0.id', $invitation->id);
        $this->post($url.'/actions', ['action' => 'remind'])->assertRedirect($url.'/details');
        Notification::assertSentTo($bo, MemberNote::class);
        $this->assertNotNull($waiting->fresh()->reminded_at);
        $this->assertFalse(app(InvitationProgress::class)->remind($waiting->fresh())); // not twice a day

        // Bo finished on Silo: checking with the server makes the user active, and Bo is done.
        Http::fake([
            'silo.local/api/v2/admin/invitations*' => Http::response(['items' => [['id' => 'c1', 'status' => 'accepted', 'accepted_user_id' => 'u9']]]),
            'silo.local/api/v2/admin/users/u9' => Http::response(['id' => 'u9', 'username' => 'bo']),
            'silo.local/api/v2/admin/users*' => Http::response(['items' => [['id' => 'u9', 'username' => 'bo']]]),
            'silo.local/*' => Http::response([]),
        ]);
        $this->post($url.'/actions', ['action' => 'check'])->assertRedirect($url.'/details');
        $this->assertSame('done', app(InvitationProgress::class)->state($waiting->fresh())['step']);
    }
}
