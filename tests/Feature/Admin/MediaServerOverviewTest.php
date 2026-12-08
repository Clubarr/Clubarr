<?php

namespace Tests\Feature\Admin;

use App\Analytics\ActivityCollector;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MediaServerOverviewTest extends TestCase
{
    use RefreshDatabase;

    private function server(string $name, ServerType $type, array $attributes = []): MediaServer
    {
        $server = MediaServer::create($attributes + [
            'name' => $name, 'type' => $type, 'url' => 'https://private.example.test', 'api_key' => 'secret-test-key',
            'is_enabled' => true,
        ]);
        if (isset($attributes['last_checked_at']) || isset($attributes['last_error'])) {
            $server->forceFill(array_intersect_key($attributes, array_flip(['last_checked_at', 'last_error'])))->save();
        }

        return $server;
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Http::fake();
    }

    public function test_overview_counts_reserved_seats_and_shows_only_fresh_observed_activity(): void
    {
        $plex = $this->server('A Plex', ServerType::Plex, ['capacity' => 3, 'last_checked_at' => now()]);
        $silo = $this->server('B Silo', ServerType::Silo, ['last_checked_at' => now()]);
        $this->server('C Emby', ServerType::Emby, ['last_checked_at' => now()->subHour()]);
        $this->server('D Jellyfin', ServerType::Jellyfin, ['is_enabled' => false]);
        foreach ([AccountStatus::Active, AccountStatus::Pending, AccountStatus::Disabled] as $status) {
            User::factory()->create()->serverAccounts()->create(['media_server_id' => $plex->id, 'status' => $status]);
        }
        $held = new Invitation(['expires_at' => now()->addDay(), 'max_uses' => 1]);
        $held->forceFill(['from_waitlist' => true]);
        $held->assignCode();
        $held->save();
        $held->mediaServers()->attach($plex->id);
        ServerCheck::create(['media_server_id' => $plex->id, 'up' => true, 'checked_at' => now(), 'response_ms' => 17]);
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [
            $plex->id => ['state' => 'ok', 'streams' => 2],
            $silo->id => ['state' => 'unsupported'],
        ], 'sessions' => [['serverId' => $plex->id, 'title' => 'Private title']]], 600);

        $this->studio('/admin/media-servers', 'MediaServers')
            ->assertJsonPath('props.totals.servers', 4)
            ->assertJsonPath('props.totals.online', 2)
            ->assertJsonPath('props.totals.accounts', 3)
            ->assertJsonPath('props.totals.streams', 2)
            ->assertJsonPath('props.totals.measuredServers', 1)
            ->assertJsonPath('props.records.data.0.occupied', 3)
            ->assertJsonPath('props.records.data.0.held', 1)
            ->assertJsonPath('props.records.data.0.active', 1)
            ->assertJsonPath('props.records.data.0.pending', 1)
            ->assertJsonPath('props.records.data.0.full', true)
            ->assertJsonPath('props.records.data.0.responseMs', 17)
            ->assertJsonPath('props.records.data.1.activityState', 'unsupported')
            ->assertJsonPath('props.records.data.1.streams', null)
            ->assertJsonPath('props.records.data.2.status', 'stale')
            ->assertJsonPath('props.records.data.3.status', 'disabled')
            ->assertDontSee('secret-test-key')->assertDontSee('private.example.test')->assertDontSee('Private title');
        Http::assertNothingSent();
    }

    public function test_search_and_filters_are_global_and_old_streams_are_not_zero(): void
    {
        $server = $this->server('Living room', ServerType::Jellyfin, ['last_checked_at' => now(), 'last_error' => 'private failure']);
        $this->server('Cinema', ServerType::Plex, ['last_checked_at' => now()]);
        Cache::put(ActivityCollector::LIVE, ['at' => now()->subHour()->toIso8601String(), 'servers' => [
            $server->id => ['state' => 'ok', 'streams' => 4],
        ], 'sessions' => []], 600);
        $this->studio('/admin/media-servers?search=Living&type=jellyfin&status=attention', 'MediaServers')
            ->assertJsonPath('props.records.total', 1)
            ->assertJsonPath('props.records.data.0.id', $server->id)
            ->assertJsonPath('props.records.data.0.streams', null)
            ->assertJsonPath('props.totals.streams', null)
            ->assertJsonPath('props.totals.servers', 2)
            ->assertDontSee('private failure');
        $this->studio('/admin/media-servers?type=plex&status=attention', 'MediaServers')->assertJsonPath('props.records.total', 0);
        Http::assertNothingSent();
    }

    public function test_dashboard_is_scoped_to_one_server_and_uses_stored_history(): void
    {
        $server = $this->server('Cinema', ServerType::Jellyfin, ['capacity' => 3, 'last_checked_at' => now()]);
        $other = $this->server('Private second server', ServerType::Plex, ['last_checked_at' => now()]);
        $server->libraries()->create(['name' => 'Films', 'external_id' => 'films', 'kind' => 'movie']);
        $other->libraries()->create(['name' => 'Private library', 'external_id' => 'secret-library', 'kind' => 'movie']);
        User::factory()->create()->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active]);
        User::factory()->create()->serverAccounts()->create(['media_server_id' => $other->id, 'status' => AccountStatus::Pending]);
        ServerCheck::create(['media_server_id' => $server->id, 'up' => true, 'checked_at' => now()->subMinutes(2), 'response_ms' => 15]);
        ServerCheck::create(['media_server_id' => $server->id, 'up' => false, 'checked_at' => now()->subMinutes(3), 'error' => 'private failure']);
        ServerCheck::create(['media_server_id' => $other->id, 'up' => true, 'checked_at' => now(), 'response_ms' => 999]);
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [
            $server->id => ['state' => 'ok', 'streams' => 2],
            $other->id => ['state' => 'ok', 'streams' => 1],
        ], 'sessions' => [
            ['serverId' => $server->id, 'decision' => 'direct_play', 'title' => 'Private title'],
            ['serverId' => $server->id, 'decision' => null],
            ['serverId' => $other->id, 'decision' => 'transcode'],
            ['serverId' => $server->id, 'decision' => 'transcode', 'stale' => true],
        ]], 600);

        $this->studio('/admin/media-servers/'.$server->id.'/dashboard', 'MediaServerDashboard')
            ->assertJsonPath('props.server.id', $server->id)
            ->assertJsonPath('props.server.active', 1)
            ->assertJsonPath('props.server.pending', 0)
            ->assertJsonPath('props.server.streams', 2)
            ->assertJsonPath('props.activity.directPlay', 1)
            ->assertJsonPath('props.activity.transcode', 0)
            ->assertJsonPath('props.activity.unknown', 1)
            ->assertJsonPath('props.health.uptime.24h', 50)
            ->assertJsonCount(24, 'props.health.latency')
            ->assertJsonCount(1, 'props.health.failures')
            ->assertJsonPath('props.libraries.0.name', 'Films')
            ->assertJsonCount(1, 'props.libraries')
            ->assertDontSee('Private library')->assertDontSee('Private second server')->assertDontSee('Private title')
            ->assertDontSee('private failure')->assertDontSee('secret-test-key')->assertDontSee('private.example.test');
        Http::assertNothingSent();
    }

    public function test_dashboard_preserves_permissions_and_unknown_health(): void
    {
        $server = $this->server('Silo', ServerType::Silo);
        $url = '/admin/media-servers/'.$server->id.'/dashboard';
        $this->studio($url, 'MediaServerDashboard')
            ->assertJsonPath('props.server.activityState', 'unsupported')
            ->assertJsonPath('props.activity', null)
            ->assertJsonPath('props.health.uptime.24h', null)
            ->assertJsonPath('props.health.samples', 0);
        $role = StaffRole::create(['name' => 'Server only', 'permissions' => [Permission::SERVERS]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]))->flushSession();
        $this->studio($url, 'MediaServerDashboard')
            ->assertJsonPath('props.health', null)
            ->assertJsonPath('props.activity', null)
            ->assertJsonPath('props.server.activityState', 'restricted')
            ->assertJsonPath('props.links.requests', null);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']))->flushSession();
        $this->get($url)->assertForbidden();
    }

    public function test_server_only_staff_cannot_read_live_activity_or_system_health_link(): void
    {
        $server = $this->server('Cinema', ServerType::Plex, ['last_checked_at' => now()]);
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [
            $server->id => ['state' => 'ok', 'streams' => 9],
        ], 'sessions' => []], 600);
        $role = StaffRole::create(['name' => 'Server only', 'permissions' => [Permission::SERVERS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        $this->actingAs($staff)->flushSession();
        $this->studio('/admin/media-servers', 'MediaServers')
            ->assertJsonPath('props.canViewLive', false)
            ->assertJsonPath('props.totals.streams', null)
            ->assertJsonPath('props.records.data.0.activityState', 'restricted')
            ->assertJsonPath('props.urls.analyticsServers', null)
            ->assertJsonPath('props.urls.live', null);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']))->flushSession();
        $this->get('/admin/media-servers')->assertForbidden();
    }
}
