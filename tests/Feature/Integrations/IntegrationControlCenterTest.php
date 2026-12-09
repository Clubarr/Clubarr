<?php

namespace Tests\Feature\Integrations;

use App\Analytics\ActivityCollector;
use App\Enums\ServerType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Integrations\IntegrationOverview;
use App\Integrations\ReadResilience;
use App\MediaServers\ServerHttp;
use App\Models\MediaServer;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationControlCenterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?string $role = null): User
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);

        return User::factory()->create(['is_admin' => true, 'admin_role' => $role]);
    }

    private function server(string $url, bool $enabled = true): MediaServer
    {
        return MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Private media', 'url' => $url, 'api_key' => 'private-server-key', 'is_enabled' => $enabled]);
    }

    public function test_empty_configuration_lists_ten_providers_without_making_remote_calls(): void
    {
        Http::fake();
        $overview = IntegrationOverview::for($this->admin());

        $this->assertCount(10, $overview);
        $this->assertSame(array_fill(0, 10, 'unconfigured'), array_column($overview, 'status'));
        $this->assertSame(array_fill(0, 10, null), array_column($overview, 'latency_ms'));
        Http::assertNothingSent();
    }

    public function test_endpoint_ports_stale_observations_and_disabled_servers_are_distinguished(): void
    {
        $admin = $this->admin();
        $one = $this->server('http://media.test:8096');
        $two = $this->server('http://media.test:8097');
        $three = $this->server('http://media.test:8098', false);
        IntegrationHealth::record('Private media', $one->url, true, 200, latencyMs: 42);
        $this->travel(16)->minutes();
        IntegrationHealth::record('Private media', $two->url, false, 503, 'private-server-key', 100);
        $rows = collect(IntegrationOverview::for($admin))->keyBy('id');

        $this->assertSame('stale', $rows['media:'.$one->id]['status']);
        $this->assertSame(42, $rows['media:'.$one->id]['latency_ms']);
        $this->assertSame('fail', $rows['media:'.$two->id]['status']);
        $this->assertSame(503, $rows['media:'.$two->id]['last_status']);
        $this->assertSame('disabled', $rows['media:'.$three->id]['status']);
        $this->assertStringNotContainsString('private-server-key', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public function test_global_and_per_server_arr_connections_have_distinct_rows(): void
    {
        $admin = $this->admin();
        $server = $this->server('http://media.test');
        $server->update(['request_settings' => ['movie' => ['url' => 'http://arr.test:7879', 'key' => 'private-arr-key', 'profile' => 1, 'root' => '/movies']]]);
        app(SiteSettings::class)->set(['radarr_url' => 'http://arr.test:7878', 'radarr_api_key' => 'private-global-key']);
        IntegrationHealth::record('Radarr', 'http://arr.test:7879/api/v3', true, 200);
        $rows = collect(IntegrationOverview::for($admin))->keyBy('id');

        $this->assertSame('unknown', $rows['global:radarr']['status']);
        $this->assertSame('ok', $rows['arr:'.$server->id.':movie']['status']);
        $this->assertStringNotContainsString('private-arr-key', json_encode($rows, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('private-global-key', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public function test_http_observation_contains_measured_duration_and_circuit_state(): void
    {
        $admin = $this->admin();
        config(['clubarr.integration_resilience' => true]);
        $server = $this->server('http://media.test');
        Http::fake(['media.test/*' => Http::response([], 200)]);
        (new ServerHttp($server->url, [], $server->name))->json('GET', '/System/Info');
        $rows = collect(IntegrationOverview::for($admin))->keyBy('id');
        $this->assertIsInt($rows['media:'.$server->id]['latency_ms']);
        $this->assertGreaterThanOrEqual(0, $rows['media:'.$server->id]['latency_ms']);

        $permit = ReadResilience::begin($server->name, $server->url);
        ReadResilience::finish($permit, 429, '120');
        $rows = collect(IntegrationOverview::for($admin))->keyBy('id');
        $this->assertSame('cooldown', $rows['media:'.$server->id]['circuits'][0]['state']);
        $this->travel(120)->seconds();
        $rows = collect(IntegrationOverview::for($admin))->keyBy('id');
        $this->assertSame('recovery_due', $rows['media:'.$server->id]['circuits'][0]['state']);
    }

    public function test_integration_only_staff_cannot_read_media_server_diagnostics(): void
    {
        $role = StaffRole::create(['name' => 'Connections only', 'permissions' => [Permission::INTEGRATIONS]]);
        $admin = $this->admin($role->key);
        $this->server('http://private-host.test:8096');
        $response = $this->actingAs($admin)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '',
        ])->get('/admin/connections')->assertOk()->assertJsonPath('component', 'IntegrationSettings')
            ->assertJsonCount(6, 'props.integrationOverview');
        $this->assertStringNotContainsString('private-host.test', (string) $response->getContent());
        $this->assertStringNotContainsString('private-server-key', (string) $response->getContent());
    }

    public function test_monitoring_diagnostics_are_cache_only_and_permission_scoped(): void
    {
        $admin = $this->admin();
        $server = $this->server('http://media.test');
        $server->update(['monitoring_source' => 'auto', 'tracearr_server_id' => '7ba31a8d-c4d0-41ce-b5ef-fb902926325c']);
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [
            $server->id => ['state' => 'ok', 'streams' => 2, 'source' => 'tracearr', 'fallback' => true],
        ], 'sessions' => []]);
        Http::fake();
        $row = collect(IntegrationOverview::for($admin))->keyBy('id')['media:'.$server->id];
        $this->assertSame(['auto', true, 'tracearr', true, 2], [$row['monitoring']['policy'], $row['monitoring']['mapped'], $row['monitoring']['source'], $row['monitoring']['fallback'], $row['monitoring']['streams']]);
        $role = StaffRole::create(['name' => 'Servers without activity', 'permissions' => [Permission::SERVERS, Permission::INTEGRATIONS]]);
        $staff = $this->admin($role->key);
        $row = collect(IntegrationOverview::for($staff))->keyBy('id')['media:'.$server->id];
        $this->assertNull($row['monitoring']['streams']);
        $this->assertNull($row['monitoring']['source']);
        Http::assertNothingSent();
    }

    public function test_removing_global_arr_connection_preserves_server_specific_configuration(): void
    {
        $admin = $this->admin();
        $server = $this->server('http://media.test');
        $server->update(['request_settings' => ['movie' => ['url' => 'http://arr.test', 'key' => 'private-arr-key', 'profile' => 1, 'root' => '/movies']]]);
        app(SiteSettings::class)->set(['radarr_url' => 'http://arr.test', 'radarr_api_key' => 'private-global-key']);
        Http::fake();
        $this->actingAs($admin)->post('/admin/connections/radarr', ['url' => '', 'test' => false])->assertRedirect();
        $this->assertSame('', app(SiteSettings::class)->get('radarr_url'));
        $this->assertSame('private-arr-key', $server->fresh()->request_settings['movie']['key']);
        Http::assertNothingSent();
    }

    public function test_tracearr_cannot_be_removed_while_an_enabled_server_depends_on_it(): void
    {
        $admin = $this->admin();
        $server = $this->server('http://media.test');
        $server->update(['monitoring_source' => 'tracearr']);
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tracearr.test', 'tracearr_api_key' => 'private-key']);
        Http::fake();
        $this->actingAs($admin)->post('/admin/connections/tracearr', ['url' => '', 'test' => false])->assertSessionHasErrors('url');
        $this->assertSame('http://tracearr.test', app(SiteSettings::class)->get('tracearr_url'));
        Http::assertNothingSent();
    }

    public function test_shared_arr_rows_group_only_identical_credentials_and_can_be_removed_individually(): void
    {
        $admin = $this->admin();
        $servers = [];
        foreach (['same-key', 'same-key', 'different-key'] as $i => $key) {
            $server = $this->server('http://media.test:'.(8096 + $i));
            $server->update(['request_settings' => ['movie' => ['url' => 'http://arr.test', 'key' => $key, 'profile' => 1, 'root' => '/movies']]]);
            $servers[] = $server;
        }
        $rows = collect(IntegrationOverview::for($admin))->keyBy('id');
        $first = $rows['arr:'.$servers[0]->id.':movie'];
        $this->assertSame($first['shared_group'], $rows['arr:'.$servers[1]->id.':movie']['shared_group']);
        $this->assertNotSame($first['shared_group'], $rows['arr:'.$servers[2]->id.':movie']['shared_group']);
        $this->assertStringNotContainsString('same-key', json_encode($rows, JSON_THROW_ON_ERROR));
        $this->actingAs($admin)->post('/admin/request-settings/'.$servers[0]->id, ['type' => 'movie', 'enabled' => false, 'return_to_integrations' => true])->assertRedirect('/admin/connections');
        $this->assertNull($servers[0]->fresh()->request_settings);
        $this->assertNotNull($servers[1]->fresh()->request_settings);
    }

    public function test_manual_probe_uses_saved_credentials_and_rejects_member_access(): void
    {
        $admin = $this->admin();
        app(SiteSettings::class)->set(['radarr_url' => 'http://arr.test', 'radarr_api_key' => 'private-key']);
        Http::preventStrayRequests()->fake(['arr.test/api/v3/system/status' => Http::response(['appName' => 'Radarr', 'version' => '5'])]);
        $this->actingAs($admin)->post('/admin/connections/check', ['target' => 'global:radarr'])->assertRedirect('/admin/connections');
        Http::assertSent(fn ($request) => $request->hasHeader('X-Api-Key', 'private-key'));
        $this->actingAs(User::factory()->create())->post('/admin/connections/check', ['target' => 'global:radarr'])->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_member_cannot_open_control_center(): void
    {
        $this->admin();
        $this->actingAs(User::factory()->create())->get('/admin/connections')->assertForbidden();
    }
}
