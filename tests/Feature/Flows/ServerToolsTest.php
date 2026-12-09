<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Services\PlexFinder;
use App\Services\PlexLogin;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ServerToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->actingAs($this->admin);
    }

    public function test_the_media_workspace_connects_a_server_and_keeps_keys_out_of_the_form(): void
    {
        Http::fake([
            'jf.local/System/Info' => Http::response(['ServerName' => 'Home', 'Version' => '10.11.0', 'Id' => 's1']),
            'jf.local/Library/MediaFolders' => Http::response(['Items' => [['Id' => 'a', 'Name' => 'Movies']]]),
        ]);
        $data = ['type' => 'jellyfin', 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'a-private-key', 'is_enabled' => true];
        $this->get('/admin/media-servers/new')->assertOk();
        $this->post('/admin/media-servers/new', $data)->assertRedirect('/admin/media-servers');
        $server = MediaServer::query()->sole();
        $this->assertSame('10.11.0', $server->setting('version'));
        $this->assertSame('Movies', $server->libraries()->sole()->name);
        $path = '/admin/media-servers/'.$server->id.'/connection';
        $this->get($path)->assertOk()->assertDontSee('a-private-key');

        Http::assertSentCount(2);
        $this->post($path, array_replace($data, ['api_key' => null, 'url' => 'http://other.local']))
            ->assertSessionHasErrors('api_key');
        $this->post($path, array_replace($data, ['api_key' => null, 'name' => 'New name']))
            ->assertRedirect('/admin/media-servers');
        Http::assertSentCount(2);
        $this->assertSame('New name', $server->fresh()->name);
        $this->assertSame('a-private-key', $server->fresh()->api_key);
    }

    public function test_vue_integration_test_does_not_store_the_key_until_saved(): void
    {
        Http::fake([
            'radarr.local/api/v3/system/status' => Http::response(['appName' => 'Radarr', 'version' => '5.0']),
        ]);
        $path = '/admin/connections/radarr';
        $data = ['url' => 'http://radarr.local', 'api_key' => 'radarr-key'];
        $this->post($path, $data + ['test' => true])->assertRedirect('/admin/connections?provider=radarr');
        $this->assertSame('', app(SiteSettings::class)->get('radarr_api_key'));
        $this->post($path, $data)->assertRedirect('/admin/connections?provider=radarr');
        $this->assertSame('radarr-key', app(SiteSettings::class)->get('radarr_api_key'));
        $this->get('/admin/connections')->assertOk()->assertDontSee('radarr-key');
    }

    public function test_the_test_button_checks_without_saving(): void
    {
        Http::fake([
            'jf.local/System/Info' => Http::response(['ServerName' => 'Home', 'Version' => '10.11.0', 'Id' => 's1']),
            'jf.local/Library/MediaFolders' => Http::response(['Items' => [['Id' => 'a', 'Name' => 'Movies']]]),
        ]);
        $this->postJson('/admin/media-servers/connection-test', ['type' => 'jellyfin', 'url' => 'http://jf.local', 'api_key' => 'k'])
            ->assertOk()->assertJsonPath('name', 'Home');
        $this->assertSame(0, MediaServer::count());
    }

    public function test_sync_updates_members_from_the_server_and_remembers_the_version(): void
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $member = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'x']);
        $paused = ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id, 'remote_id' => 'u1', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        $other = User::create(['name' => 'B', 'email' => 'b@example.com', 'password' => 'x']);
        ServerAccount::create(['user_id' => $other->id, 'media_server_id' => $server->id, 'remote_id' => 'gone', 'remote_username' => 'bob', 'status' => AccountStatus::Active]);
        Http::fake([
            'jf.local/System/Info' => Http::response(['ServerName' => 'Home', 'Version' => '10.11.2', 'Id' => 's1']),
            'jf.local/Library/MediaFolders' => Http::response(['Items' => []]),
            'jf.local/Users' => Http::response([['Id' => 'u1', 'Name' => 'anna2', 'Policy' => ['IsDisabled' => true]]]),
        ]);

        $this->post('/admin/media-servers/'.$server->id.'/tools', ['action' => 'sync'])->assertRedirect('/admin/media-servers/'.$server->id.'/connection');

        $this->assertSame([AccountStatus::Disabled, 'anna2'], [$paused->fresh()->status, $paused->fresh()->remote_username]);
        $this->assertSame('10.11.2', $server->fresh()->setting('version'));
    }

    public function test_find_plex_scans_only_the_private_network_clubarr_is_opened_on(): void
    {
        $this->assertSame('192.168.1', PlexFinder::networkOf('192.168.1.235'));
        $this->assertSame('10.0.0', PlexFinder::networkOf('10.0.0.5'));
        foreach (['8.8.8.8', 'clubarr.example.com', '::1', null] as $notPrivate) {
            $this->assertNull(PlexFinder::networkOf($notPrivate));
        }
    }

    public function test_find_plex_fills_in_the_address_of_a_server_on_the_network(): void
    {
        config(['app.url' => 'http://192.168.1.235:8087']);
        Http::fake([
            'http://192.168.1.235:32401/identity' => Http::response(['MediaContainer' => ['machineIdentifier' => 'm1', 'version' => '1.41.3']]),
            '*' => Http::response('', 404),
        ]);

        $this->postJson('/admin/media-servers/plex', ['action' => 'find'])->assertOk()
            ->assertJsonPath('servers.0.uri', 'http://192.168.1.235:32401');
        Http::assertNotSent(fn ($r) => $r->hasHeader('X-Plex-Token'));
        Http::assertNotSent(fn ($r) => ! str_starts_with($r->url(), 'http://192.168.1.'));
    }

    public function test_find_plex_with_the_token_lists_the_accounts_servers_and_tries_each_address(): void
    {
        Http::fake([
            'plex.tv/api/v2/resources*' => Http::response([
                ['name' => 'Phone', 'provides' => 'player', 'owned' => true, 'connections' => []],
                ['name' => 'Friend', 'provides' => 'server', 'owned' => false, 'connections' => [['uri' => 'http://10.0.0.9:32400', 'local' => true]]],
                ['name' => 'WaffleHub', 'provides' => 'server', 'owned' => true, 'productVersion' => '1.43.5', 'connections' => [
                    ['uri' => 'https://81-1-2-3.abc.plex.direct:32400', 'local' => false, 'relay' => false],
                    ['uri' => 'https://172-17-0-11.abc.plex.direct:32400', 'local' => true, 'relay' => false],
                    ['uri' => 'https://relay.plex.direct:8443', 'local' => false, 'relay' => true],
                ]],
            ]),
            'https://172-17-0-11.abc.plex.direct:32400/identity' => Http::response(['MediaContainer' => ['machineIdentifier' => 'm1', 'version' => '1.43.5']]),
            '*' => Http::response('', 404),
        ]);

        $found = app(PlexFinder::class)->fromAccount('owner-token');
        $this->assertSame([['https://172-17-0-11.abc.plex.direct:32400', true], ['https://81-1-2-3.abc.plex.direct:32400', false]],
            array_map(fn ($s) => [$s['uri'], $s['ok']], $found));

        $this->postJson('/admin/media-servers/plex', ['action' => 'find', 'api_key' => 'owner-token'])->assertOk()
            ->assertJsonPath('servers.0.uri', 'https://172-17-0-11.abc.plex.direct:32400')->assertJsonPath('servers.0.name', 'WaffleHub');
        // The token goes to plex.tv only.
        Http::assertNotSent(fn ($r) => $r->hasHeader('X-Plex-Token') && ! str_starts_with($r->url(), 'https://plex.tv/'));
    }

    public function test_sign_in_with_plex_like_tracearr_and_the_token_never_reaches_the_browser(): void
    {
        $token = 'owner-token-'.str_repeat('x', 20);
        Http::fake([
            'plex.tv/api/v2/pins/42*' => Http::sequence()->push(['id' => 42])->push(['id' => 42, 'authToken' => $token]),
            'plex.tv/api/v2/pins*' => Http::response(['id' => 42, 'code' => 'abcd']),
            'plex.tv/api/v2/user' => Http::response(['id' => 1, 'username' => 'owner']),
            'plex.tv/api/v2/resources*' => Http::response([['name' => 'WaffleHub', 'provides' => 'server', 'owned' => true, 'productVersion' => '1.43',
                'connections' => [['uri' => 'http://192.168.1.235:32401', 'local' => true]]]]),
            'http://192.168.1.235:32401/identity' => Http::response(['MediaContainer' => ['machineIdentifier' => 'm1', 'version' => '1.43']]),
            'http://192.168.1.235:32401/' => Http::response(['MediaContainer' => ['machineIdentifier' => 'm1', 'friendlyName' => 'WaffleHub', 'version' => '1.43']]),
            'plex.tv/api/v2/servers/m1' => Http::response(['librarySections' => [['id' => 11, 'title' => 'Movies']]]),
            '*' => Http::response('', 404),
        ]);

        $url = '/admin/media-servers/plex';
        $this->postJson($url, ['action' => 'start'])->assertOk();
        $this->postJson($url, ['action' => 'check'])->assertOk()->assertJsonPath('name', null);
        $this->postJson($url, ['action' => 'check'])->assertOk()->assertJsonPath('name', 'owner')->assertDontSee($token);
        $this->postJson($url, ['action' => 'find'])->assertOk()->assertJsonPath('servers.0.uri', 'http://192.168.1.235:32401')->assertDontSee($token);
        $this->post('/admin/media-servers/new', ['type' => 'plex', 'name' => 'WaffleHub', 'url' => 'http://192.168.1.235:32401', 'is_enabled' => true])->assertRedirect();

        $this->assertSame($token, MediaServer::sole()->api_key);
        $this->assertFalse(session()->has('studio.plex'));
    }

    public function test_an_invitation_link_can_be_mailed_when_mail_is_set_up(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);

        $this->post('/admin/invitations', ['servers' => [['id' => $server->id]], 'max_uses' => 1,
            'send_to' => 'friend@example.com', 'greeting' => 'Velkommen!'])->assertRedirect('/admin/invitations');

        Notification::assertSentOnDemand(InvitationLink::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'friend@example.com');
        $this->assertSame(1, Invitation::count());
    }

    public function test_admins_get_a_way_to_the_admin_from_the_members_side(): void
    {
        $this->get('/')->assertSee(json_encode(url('/admin')), false);
        $member = User::create(['name' => 'M', 'email' => 'm@example.com', 'password' => 'x']);
        $this->actingAs($member)->get('/')->assertDontSee(json_encode(url('/admin')), false);
    }

    public function test_plex_sends_the_window_back_to_clubarr_and_never_off_site(): void
    {
        Http::preventStrayRequests()->fake(['https://plex.tv/api/v2/pins?strong=true' => Http::response(['id' => 42, 'code' => 'abcd'])]);

        $pin = app(PlexLogin::class)->start(url('/admin/media-servers/create'));

        $this->assertStringContainsString('forwardUrl='.urlencode(route('filament.app.plex.return')), $pin['url']);
        $this->get('/plex/return')->assertOk()->assertSee('href="'.url('/admin/media-servers/create').'"', false);

        foreach (['https://evil.example/x', '//evil.example/x', '/\\evil.example', 'javascript:alert(1)'] as $bad) {
            $this->assertSame('/', PlexLogin::localPath($bad));
        }
        $this->assertSame('/join/ABC?x=1', PlexLogin::localPath(url('/join/ABC?x=1')));
    }

    public function test_settings_has_tabs_and_one_test_button_per_integration(): void
    {
        Http::fake(['tr.local/api/v2/public/servers' => Http::response(['data' => [['server_id' => '7ba31a8d-c4d0-41ce-b5ef-fb902926325c', 'server_type' => 'plex']]])]);
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tr.local', 'tracearr_api_key' => 'trr_pub_x']);

        $this->studio('/admin/settings', 'AdminSettings')->assertJsonPath('props.tab', 'general')->assertSee(['General', 'Security', 'Waiting list']);
        $this->studio('/admin/integrations', 'IntegrationSettings')->assertDontSee('trr_pub_x');
        $this->post('/admin/connections/tracearr', ['url' => 'http://tr.local', 'test' => true])
            ->assertRedirect('/admin/connections?provider=tracearr')->assertInertiaFlash('notice', 'Connection works.');
    }

    public function test_discord_settings_can_register_commands_without_returning_secrets(): void
    {
        Http::preventStrayRequests()->fake(['discord.com/api/v10/applications/111/guilds/222/commands' => Http::response([])]);
        $this->post('/admin/integrations/discord', [
            'action' => 'register', 'discord_client_id' => '111', 'discord_guild_id' => '222',
            'discord_client_secret' => 'admin-discord-secret', 'discord_bot_token' => 'admin-discord-token',
        ])->assertRedirect('/admin/integrations/discord')->assertInertiaFlash('notice', 'The commands are on your Discord server.');
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request->header('Authorization') === ['Bot admin-discord-token']);
        $this->studio('/admin/integrations/discord', 'AdminDiscordSettings')->assertDontSee('admin-discord-secret')->assertDontSee('admin-discord-token');
        $this->post('/admin/integrations/discord', ['action' => 'save', 'discord_client_id' => 'invalid', 'discord_bot_token' => 'unsaved-secret'])
            ->assertSessionHasErrors('discord_client_id');
        $this->assertNull(session()->getOldInput('discord_bot_token'));
    }
}
