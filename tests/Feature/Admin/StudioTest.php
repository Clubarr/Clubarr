<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Http\Middleware\HandleInertiaRequests;
use App\MediaServers\Data\PlexIdentity;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\User;
use App\Services\GroupRules;
use App\Services\InvitationMaker;
use App\Services\InvitationProblem;
use App\Services\PlexLogin;
use App\Services\Redeemer;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StudioTest extends TestCase
{
    use RefreshDatabase;

    private function inertiaHeaders(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? ''];
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function server(string $name): MediaServer
    {
        return MediaServer::query()->create([
            'name' => $name, 'url' => 'https://'.strtolower($name).'.example.test',
            'type' => ServerType::Jellyfin, 'api_key' => 'sensitive-test-key', 'is_enabled' => true,
        ]);
    }

    public function test_member_gets_only_their_own_accounts(): void
    {
        $this->admin();
        $own = User::factory()->create();
        $other = User::factory()->create();
        $own->serverAccounts()->create(['media_server_id' => $this->server('Cinema')->id, 'status' => AccountStatus::Active]);
        $other->serverAccounts()->create(['media_server_id' => $this->server('Private')->id, 'status' => AccountStatus::Active]);

        $this->get('/')->assertRedirect(route('filament.app.auth.login'));
        $this->actingAs($own)->get('/admin')->assertForbidden();
        $this->get('/admin/invitations')->assertForbidden();
        $this->withHeaders($this->inertiaHeaders())->get('/')->assertOk()
            ->assertJsonPath('component', 'MemberHome')
            ->assertJsonCount(1, 'props.accounts')
            ->assertJsonPath('props.accounts.0.watch', 'https://cinema.example.test')
            ->assertDontSee('sensitive-test-key')
            ->assertDontSee('Private');
    }

    public function test_admin_overview_requires_existing_two_factor_setup(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertRedirect();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);

        $this->withHeaders($this->inertiaHeaders())->get('/admin')->assertOk()
            ->assertJsonPath('component', 'AdminHome');
    }

    public function test_the_full_admin_directory_shows_their_account_by_default(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create(['name' => 'Member']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);

        $this->actingAs($admin);
        $directory = $this->studio('/admin/users', 'Directory')->assertJsonPath('props.role', 'all')->assertJsonCount(2, 'props.records.data');
        $directory->assertJsonPath('props.records.data.0.id', $admin->id);
        $own = $directory->json('props.records.data.0');
        $this->assertTrue($own['isSelf']);
        $this->assertTrue($own['isAdmin']);
        $this->studio('/admin/users?role=members', 'Directory')->assertJsonCount(1, 'props.records.data')->assertJsonPath('props.records.data.0.id', $member->id);
        $this->studio('/admin/users?role=admins', 'Directory')->assertJsonCount(1, 'props.records.data')
            ->assertJsonPath('props.records.data.0.id', $admin->id)->assertJsonPath('props.bulkUrl', null);
    }

    public function test_moderators_can_browse_members_without_receiving_server_configuration(): void
    {
        $fullAdmin = $this->admin();
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $member = User::factory()->create(['name' => 'A Member']);
        $server = $this->server('Hidden');
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);

        $this->actingAs($moderator)->withHeaders($this->inertiaHeaders())->get('/admin')
            ->assertOk()->assertJsonPath('props.servers', null)->assertJsonPath('props.urls.servers', null);
        $this->get('/admin/users')
            ->assertOk()->assertJsonCount(1, 'props.records.data')->assertJsonPath('props.records.data.0.id', $member->id)
            ->assertDontSee($fullAdmin->email);
        $this->get('/admin/users?role=admins')->assertJsonCount(1, 'props.records.data')->assertDontSee($fullAdmin->email);
        $this->get('/admin/media-servers')->assertForbidden();

        $this->actingAs($fullAdmin)->get('/admin/media-servers')
            ->assertOk()->assertJsonPath('props.records.data.0.id', $server->id)
            ->assertDontSee('sensitive-test-key')->assertDontSee('https://hidden.example.test');
    }

    public function test_invitation_uses_only_the_chosen_servers_libraries_and_audits_creation(): void
    {
        $admin = $this->admin();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $server = $this->server('Cinema');
        $own = $server->libraries()->create(['external_id' => 'movie-id', 'name' => 'Movies']);
        $other = $this->server('Other')->libraries()->create(['external_id' => 'private-id', 'name' => 'Other']);
        $base = ['label' => 'Friends', 'expires' => 7, 'max_uses' => 3, 'access_days' => 30];
        $this->actingAs($admin)->post('/admin/invitations', $base + ['servers' => [['id' => $server->id, 'libraries' => [$other->id]]]])
            ->assertSessionHasErrors('servers.0.libraries');
        $this->assertDatabaseCount('invitations', 0);
        $this->post('/admin/invitations', $base + ['servers' => [['id' => $server->id, 'libraries' => [$own->id]], ['id' => $other->media_server_id]]])
            ->assertRedirect('/admin/invitations')->assertSessionHas('inertia.flash_data.createdLink');

        $invite = Invitation::query()->sole();
        $this->assertSame(3, $invite->max_uses);
        $this->assertSame(['movie-id'], $invite->libraryIdsFor($invite->mediaServers()->whereKey($server->id)->sole()));
        $this->assertSame(2, $invite->mediaServers()->count());
        $this->assertSame($admin->id, $invite->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.created']);
        $this->withHeaders($this->inertiaHeaders())->get('/admin/invitations?search=Friends')->assertOk()
            ->assertJsonPath('component', 'Invitations')
            ->assertJsonPath('props.invitations.data.0.name', 'Friends')
            ->assertJsonPath('props.invitations.data.0.accessDays', 30)
            ->assertJsonPath('props.totals.open', 1)
            ->assertJsonMissingPath('props.invitations.data.0.code_secret');
        $invite->update(['expires_at' => now()->subHour()]);
        $this->studio('/admin/invitations?status=expired', 'Invitations')
            ->assertJsonPath('props.invitations.data.0.state', 'Expired')->assertJsonPath('props.totals.open', 0);
    }

    public function test_admin_can_use_a_vue_template_for_single_use_invitation_links(): void
    {
        $admin = $this->admin();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '0']);
        $server = $this->server('Cinema');
        $this->actingAs($admin)->post('/admin/invitations', [
            'label' => 'Guests', 'template' => true, 'expires' => 7, 'greeting' => 'Welcome',
            'servers' => [['id' => $server->id]],
        ])->assertRedirect('/admin/invitations?status=templates');
        $template = Invitation::query()->sole();
        $this->assertTrue($template->is_template);
        $this->assertFalse($template->isUsable());
        $this->get('/admin/invitations?status=templates', $this->inertiaHeaders())
            ->assertOk()->assertJsonPath('props.invitations.data.0.state', 'Template');

        $this->post('/admin/invitations/bulk', ['template_id' => $template->id, 'emails' => "one@example.test\ntwo@example.test", 'expires' => 2])
            ->assertRedirect('/admin/invitations')->assertSessionHas('inertia.flash_data.batchLinks');
        $created = Invitation::query()->where('is_template', false)->with('mediaServers')->orderBy('id')->get();
        $this->assertSame(['one@example.test', 'two@example.test'], $created->pluck('label')->all());
        $this->assertTrue($created->every(fn (Invitation $invite) => $invite->max_uses === 1 && $invite->isUsable() && $invite->greeting === 'Welcome'));

        $expires = now()->addDays(3)->startOfMinute();
        $this->post('/admin/invitations/'.$template->id.'/actions', [
            'action' => 'use-template', 'label' => 'Movie night',
            'expires_at' => $expires->format('Y-m-d\TH:i'), 'greeting' => 'Enjoy the movie',
        ])->assertRedirect('/admin/invitations/'.$template->id.'/details')->assertSessionHas('inertia.flash_data.createdLink');
        $invite = Invitation::query()->where('label', 'Movie night')->sole();
        $this->assertTrue($invite->expires_at->equalTo($expires));
        $this->assertSame('Enjoy the movie', $invite->greeting);
        $this->assertSame('Welcome', $template->fresh()->greeting);
    }

    public function test_admin_can_show_rotate_and_withdraw_a_link_without_revealing_it_in_the_list(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $maker = app(InvitationMaker::class);
        [$invite, $oldCode] = $maker->create(['label' => 'Friends', 'max_uses' => 3], [$this->server('Cinema')->id => ['library_ids' => null]], $admin);
        $invite->increment('uses');
        $url = '/admin/invitations/'.$invite->id;

        $this->actingAs($member)->post($url.'/link')->assertForbidden();
        $this->post($url.'/rotate')->assertForbidden();
        $this->post($url.'/withdraw')->assertForbidden();
        $this->actingAs($admin)->withHeaders($this->inertiaHeaders())->get('/admin/invitations')
            ->assertOk()->assertDontSee($oldCode);
        $this->post($url.'/link', ['status' => 'open'])
            ->assertRedirect('/admin/invitations?status=open')
            ->assertSessionHas('inertia.flash_data.createdLink', InvitationMaker::link($oldCode));
        $this->post($url.'/rotate')->assertRedirect()->assertSessionHas('inertia.flash_data.createdLink');
        $fresh = $invite->fresh();
        $newCode = $fresh->code();
        $this->assertNotSame($oldCode, $newCode);
        $this->assertNull(Invitation::findByCode($oldCode));
        $this->assertSame(1, $fresh->uses);
        try {
            app(Redeemer::class)->redeem($invite, $member, null, 'member', null, null);
            $this->fail('A request holding the old code must not redeem the rotated invitation.');
        } catch (InvitationProblem) {
            $this->assertSame(1, $invite->fresh()->uses);
        }

        $this->post($url.'/withdraw')->assertRedirect();
        $this->post($url.'/withdraw')->assertRedirect();
        $this->assertDatabaseCount('invitations', 1);
        $this->assertNotNull($invite->fresh()->revoked_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'invitation.revoked')->count());
        $this->get('/admin/invitations?status=withdrawn')->assertOk()
            ->assertJsonPath('props.invitations.data.0.state', 'Withdrawn')
            ->assertJsonPath('props.invitations.data.0.showLink', null);
    }

    public function test_statistics_load_only_the_signed_in_members_history(): void
    {
        $this->admin();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $server = $this->server('Cinema');
        foreach ([$member, $other] as $user) {
            $user->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active, 'remote_id' => (string) $user->id]);
        }
        foreach ([[$member, 'My film'], [$other, 'Private film']] as [$user, $title]) {
            Cache::put('clubarr:member-history:'.$user->id, ['plays' => [[
                'started_at' => now()->toIso8601String(), 'duration_ms' => 3600000, 'media_type' => 'movie',
                'media_title' => $title, 'device' => 'TV',
            ]], 'resume' => []]);
        }
        $this->get('/my-stats')->assertRedirect();
        $headers = $this->inertiaHeaders() + [
            'X-Inertia-Partial-Component' => 'MemberStats', 'X-Inertia-Partial-Data' => 'numbers',
        ];
        $this->actingAs($member)->withHeaders($headers)->get('/my-stats')->assertOk()
            ->assertJsonPath('props.numbers.month.titles.0.title', 'My film')
            ->assertJsonPath('props.numbers.month.hours', 1)
            ->assertJsonPath('props.numbers.month.recent.0.title', 'My film')
            ->assertJsonPath('props.numbers.month.recent.0.device', 'TV')
            ->assertJsonMissingPath('props.numbers.year.people')
            ->assertDontSee('Private film');
    }

    public function test_member_statistics_filter_by_the_members_media_server_types(): void
    {
        $this->admin();
        $member = User::factory()->create();
        foreach ([ServerType::Plex, ServerType::Silo] as $type) {
            $server = MediaServer::create(['name' => $type->label(), 'url' => 'https://server.example.test', 'api_key' => 'not-in-browser', 'type' => $type]);
            $member->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active]);
        }
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tracearr.test', 'tracearr_api_key' => 'test-key']);
        $member->serverAccounts()->update(['remote_username' => 'watcher']);
        $play = ['username' => 'watcher', 'started_at' => now()->toIso8601String(), 'duration_ms' => 3600000, 'media_type' => 'movie'];
        Cache::put('clubarr:watch:year', [
            $play + ['server_type' => 'plex', 'media_title' => 'Plex title'],
            $play + ['server_type' => 'silo', 'media_title' => 'Silo title'],
            ['username' => 'another-user', 'server_type' => 'silo', 'media_title' => 'Another title'] + $play,
        ]);
        $this->actingAs($member);
        $this->studio('/my-stats?server=silo', 'MemberStats')->assertJsonPath('props.selectedServer', 'silo')
            ->assertJsonCount(2, 'props.serverOptions')->assertDontSee('test-key');
        $this->studio('/my-stats?server=silo', 'MemberStats', 'numbers')->assertJsonPath('props.numbers.month.plays', 1)
            ->assertJsonPath('props.numbers.month.recent.0.title', 'Silo title')->assertDontSee('Plex title')->assertDontSee('Another title');
        $this->studio('/my-stats?server=emby', 'MemberStats')->assertJsonPath('props.selectedServer', null);
    }

    public function test_member_directory_filters_by_configuration_and_remaining_quota(): void
    {
        $full = $this->admin();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $server = $this->server('Cinema');
        $server->update(['request_settings' => ['movie' => ['url' => 'https://radarr.test', 'key' => 'private-key', 'profile' => 1, 'root' => '/film']]]);
        $exhausted = User::factory()->create(['seerr_access' => true, 'request_limit' => 1]);
        $blocked = User::factory()->create(['seerr_access' => true, 'request_limit' => 3]);
        $ready = User::factory()->create(['seerr_access' => true, 'request_limit' => 2]);
        foreach ([$exhausted, $ready] as $user) {
            $user->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active]);
            $user->mediaRequests()->create(['title' => 'Example', 'tmdb_id' => 1, 'type' => 'movie']);
        }

        $this->actingAs($full);
        foreach (['exhausted' => $exhausted, 'blocked' => $blocked, 'ready' => $ready, 'off' => $full] as $filter => $user) {
            $this->studio('/admin/users?request_filter='.$filter, 'Directory')->assertJsonCount(1, 'props.records.data')
                ->assertJsonPath('props.records.data.0.id', $user->id)
                ->assertJsonPath('props.records.data.0.requests.state', $filter)
                ->assertDontSee('private-key');
        }
        $this->studio('/admin/users?request_filter=ready', 'Directory')->assertJsonPath('props.records.data.0.requests.remaining', 1);
    }

    public function test_full_admin_can_update_and_suspend_another_admin_account(): void
    {
        $full = $this->admin();
        $other = $this->admin();
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $url = '/admin/users/'.$other->id.'/account';

        $this->actingAs($full)->post($url, ['name' => $other->name, 'email' => $other->email, 'max_streams' => 4, 'admin_note' => 'Handled by admin'])->assertRedirect($url);
        $this->assertSame(4, $other->fresh()->max_streams);
        $this->post($url.'/access', ['enabled' => false])->assertRedirect($url);
        $this->assertNotNull($other->fresh()->disabled_at);
        $this->post($url.'/access', ['enabled' => true])->assertRedirect($url);
        $this->assertNull($other->fresh()->disabled_at);
        $this->post('/admin/users/'.$full->id.'/account/access', ['enabled' => false])->assertForbidden();
        $this->actingAs($moderator)->post($url.'/access', ['enabled' => false])->assertForbidden();
    }

    public function test_admin_can_see_and_change_their_own_request_access(): void
    {
        $admin = $this->admin();
        $server = $this->server('Cinema');
        $server->update(['request_settings' => ['movie' => ['url' => 'https://radarr.test', 'key' => 'private-arr-key', 'profile' => 1, 'root' => '/movies']]]);
        $account = $admin->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Pending]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);

        $this->actingAs($admin);
        $url = '/admin/users/'.$admin->id.'/account';
        $this->studio($url, 'AdminMember')->assertJsonPath('props.requestAccess.state', 'not_allowed')
            ->assertJsonPath('props.requestAccess.servers.0.types', ['movie'])->assertDontSee('private-arr-key');
        $this->post($url.'/requests', ['seerr_access' => true, 'request_limit' => 5])->assertRedirect($url);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.requestAccess.state', 'no_access')
            ->assertJsonPath('props.requestAccess.servers.0.state', 'pending');
        $this->post($url, ['name' => 'Updated', 'email' => $admin->email])->assertRedirect($url);

        $account->update(['status' => AccountStatus::Active]);
        $this->actingAs($admin->fresh());
        $this->studio('/profile', 'MemberProfile')->assertJsonPath('props.requestAccess.state', 'enabled')
            ->assertJsonPath('props.requestAccess.limit', 5)->assertJsonPath('props.requestAccess.remaining', 5)
            ->assertJsonPath('props.requestAccess.servers.0.name', 'Cinema')->assertDontSee('private-arr-key');
        $this->post($url.'/requests', ['request_limit' => 0])->assertRedirect($url);
        $this->actingAs($admin->fresh());
        $this->studio('/profile', 'MemberProfile')->assertJsonPath('props.requestAccess.state', 'quota_exhausted');

        $group = MemberGroup::create(['name' => 'Film club', 'request_limit' => 0, 'seerr_access' => false]);
        $admin->groups()->attach($group);
        app(GroupRules::class)->apply($admin->fresh());
        $this->studio($url, 'AdminMember')->assertJsonPath('props.requestRules.request_limit', ['Film club'])
            ->assertJsonPath('props.requestAccess.allowed', false);
        $this->post($url.'/requests', [
            'override_limit' => true, 'request_limit' => null, 'override_access' => true, 'seerr_access' => true,
        ])->assertRedirect($url);
        $group->update(['request_limit' => 8]);
        app(GroupRules::class)->applyToGroup($group);
        $this->assertNull($admin->fresh()->request_limit);
        $this->assertTrue($admin->fresh()->seerr_access);

        $this->post($url.'/requests', ['override_limit' => false, 'request_limit' => null])->assertRedirect($url);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.requestAccess.limit', 8)
            ->assertJsonPath('props.requestAccess.allowed', true)
            ->assertJsonPath('props.requestOverrides', ['seerr_access']);
        $this->post($url.'/requests', ['override_access' => false, 'seerr_access' => true])->assertRedirect($url);
        $this->assertFalse($admin->fresh()->seerr_access);
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $this->actingAs($moderator)->post($url.'/requests', ['seerr_access' => false])->assertForbidden();
    }

    public function test_member_details_allow_profile_changes_but_protect_admin_roles_and_library_scope(): void
    {
        $full = $this->admin();
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $member = User::factory()->create();
        $server = $this->server('Cinema');
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Disabled, 'remote_id' => 'one']);
        Library::create(['media_server_id' => $server->id, 'external_id' => 'films', 'name' => 'Films']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);

        $this->actingAs($moderator);
        $url = '/admin/users/'.$member->id.'/account';
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.0.libraries.0.external_id', 'films');
        $this->post($url, ['name' => 'Edited Member', 'email' => $member->email, 'is_admin' => true, 'seerr_access' => true, 'request_limit' => 4])
            ->assertRedirect($url);
        $this->assertSame(['Edited Member', false, 4], [$member->fresh()->name, $member->fresh()->is_admin, $member->fresh()->request_limit]);
        $this->get('/admin/users/'.$full->id.'/account')->assertForbidden();
        $this->post('/admin/users/new', ['name' => 'No'])->assertForbidden();
        $this->post($url.'/libraries/'.$account->id, ['all' => false, 'libraries' => []])->assertSessionHasErrors('libraries');
        $this->post($url.'/libraries/'.$account->id, ['all' => false, 'libraries' => ['films']])->assertRedirect($url);
        $this->assertSame(['films'], $account->fresh()->library_ids);

        $this->actingAs($full)->post('/admin/users/new', [
            'name' => 'New Member', 'email' => 'new-member@example.test', 'password' => 'MemberPassword123',
        ])->assertRedirect();
        $this->assertFalse(User::where('email', 'new-member@example.test')->sole()->is_admin);
    }

    public function test_invitation_details_keep_restricted_libraries_and_show_progress(): void
    {
        $admin = $this->admin();
        $server = $this->server('Cinema');
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        [$invitation] = app(InvitationMaker::class)->create(['label' => 'Existing'], [$server->id => ['library_ids' => '["unavailable"]']], $admin);
        $invitation->progress()->create(['opened_at' => now()]);
        $this->actingAs($admin);
        $url = '/admin/invitations/'.$invitation->id.'/details';

        $this->studio($url, 'AdminInvitation')->assertJsonPath('props.rows.0.state', 'Opened the link')
            ->assertJsonPath('props.servers.0.libraries.0.external_id', 'unavailable')->assertJsonPath('props.invitation.selected.0.all', false);
        $data = ['label' => 'Updated', 'seerr_access' => false, 'servers' => [['id' => $server->id, 'all' => false, 'libraries' => []]]];
        $this->post($url, $data)->assertSessionHasErrors('servers');
        $data['servers'][0]['libraries'] = ['unavailable'];
        $this->post($url, $data)->assertRedirect($url);
        $fresh = $invitation->fresh();
        $this->assertSame('Updated', $fresh->label);
        $this->assertSame(['unavailable'], $fresh->libraryIdsFor($fresh->mediaServers->sole()));
    }

    public function test_plex_sign_in_does_not_send_the_owner_token_to_the_browser(): void
    {
        $admin = $this->admin();
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->mock(PlexLogin::class, function ($mock): void {
            $mock->shouldReceive('start')->once()->andReturn(['id' => '9', 'code' => 'PIN', 'url' => 'https://app.plex.tv/auth#pin']);
            $mock->shouldReceive('token')->with('9', 'PIN')->once()->andReturn('owner-secret');
            $mock->shouldReceive('identity')->with('owner-secret')->once()->andReturn(new PlexIdentity('1', 'Owner', null));
        });
        $this->actingAs($admin)->postJson('/admin/media-servers/plex', ['action' => 'start'])->assertOk()->assertJsonPath('url', 'https://app.plex.tv/auth#pin');
        $this->postJson('/admin/media-servers/plex', ['action' => 'check'])->assertOk()->assertExactJson(['name' => 'Owner']);
        $this->studio('/admin/media-servers/new', 'MediaServerSettings')->assertJsonPath('props.plexName', 'Owner')->assertDontSee('owner-secret');
        $this->actingAs($moderator)->flushSession();
        $this->postJson('/admin/media-servers/plex', ['action' => 'start'])->assertForbidden();
        $this->postJson('/admin/media-servers/connection-test', ['type' => 'jellyfin'])->assertForbidden();
    }
}
