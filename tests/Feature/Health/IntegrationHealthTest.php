<?php

namespace Tests\Feature\Health;

use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class IntegrationHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
    }

    private function server(string $name, string $url, array $connections = []): MediaServer
    {
        return MediaServer::create(['name' => $name, 'url' => $url, 'type' => ServerType::Jellyfin, 'api_key' => 'key', 'is_enabled' => true, 'request_settings' => $connections ?: null]);
    }

    private function arr(string $url): array
    {
        return ['movie' => ['url' => $url, 'key' => 'arr-key', 'profile' => 1, 'root' => '/movies']];
    }

    public function test_record_retries_a_transient_lock_timeout_without_losing_the_observation(): void
    {
        $repository = Cache::store();
        $realLock = $repository->lock('clubarr:integrations:lock', 30);
        $timeoutLock = \Mockery::mock(Lock::class);
        $timeoutLock->shouldReceive('block')->once()->with(1, \Mockery::type('callable'))->andThrow(new LockTimeoutException);
        Cache::partialMock()->shouldReceive('lock')->twice()->with('clubarr:integrations:lock', 30)->andReturn($timeoutLock, $realLock);
        Cache::shouldReceive('get')->andReturnUsing(fn (...$args) => $repository->get(...$args));
        Cache::shouldReceive('put')->andReturnUsing(fn (...$args) => $repository->put(...$args));

        IntegrationHealth::record('Retry probe', 'http://retry.test:8096', false, 503);

        $this->assertSame('fail', IntegrationHealth::observation('Retry probe', 'http://retry.test:8096')['status']);
        $this->assertCount(1, IntegrationHealth::all());
    }

    public function test_active_health_remains_indexed_when_observations_keep_arriving(): void
    {
        IntegrationHealth::record('Example', 'http://example.test', true);
        $this->travel(6)->days();
        IntegrationHealth::record('Example', 'http://example.test', false, 503);
        $this->travel(2)->days();

        $this->assertSame(['Example'], array_column(IntegrationHealth::all(), 'name'));
        $this->assertSame('fail', IntegrationHealth::all()[0]['status']);
    }

    public function test_scheduled_cache_pruning_compacts_expired_and_unconfigured_provider_entries(): void
    {
        app(SiteSettings::class)->set(['seerr_url' => 'http://active.test', 'seerr_api_key' => 'key']);
        IntegrationHealth::record('Transient', 'http://expired.test', true);
        $this->travel(6)->days();
        IntegrationHealth::record('Seerr', 'http://active.test', false, 503);
        IntegrationHealth::record('Seerr', 'http://obsolete.test', false, 503);
        IntegrationHealth::record('plex.tv', 'https://plex.tv', false, 503);
        IntegrationHealth::record('Temporary probe', 'http://probe.test', true);
        $this->travel(2)->days();

        $this->artisan('clubarr:prune-cache')->assertSuccessful();
        $rows = IntegrationHealth::all();
        $this->assertEqualsCanonicalizing(['active.test', 'plex.tv', 'probe.test'], array_column($rows, 'host'));
        $this->assertCount(3, Cache::get('clubarr:integrations'));
        $this->assertSame('fail', collect($rows)->firstWhere('host', 'active.test')['status']);
    }

    public function test_settings_changes_remove_old_global_status_but_keep_the_new_endpoint(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(['seerr_url' => 'http://old.test', 'seerr_api_key' => 'key']);
        IntegrationHealth::record('Seerr', 'http://old.test/api/v1', false, 503);
        IntegrationHealth::record('Seerr', 'http://new.test/api/v1', true);
        $settings->set(['seerr_url' => 'http://new.test']);

        $this->assertSame(['new.test'], array_column(IntegrationHealth::all(), 'host'));
        $settings->set(['seerr_url' => '', 'seerr_api_key' => '']);
        $this->assertSame([], IntegrationHealth::all());
        $this->assertEmpty(Cache::get('clubarr:integrations', []));
    }

    public function test_shared_arr_status_survives_until_the_last_configuration_is_removed(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(['radarr_url' => 'http://arr.test', 'radarr_api_key' => 'key']);
        $one = $this->server('One', 'http://one.test', $this->arr('http://arr.test'));
        $two = $this->server('Two', 'http://two.test', $this->arr('http://arr.test'));
        IntegrationHealth::record('Radarr', 'http://arr.test/api/v3', false, 503);

        $settings->set(['radarr_url' => '', 'radarr_api_key' => '']);
        $this->assertCount(1, IntegrationHealth::all());
        $one->update(['request_settings' => null]);
        $this->assertCount(1, IntegrationHealth::all());
        $two->delete();
        $this->assertSame([], IntegrationHealth::all());
    }

    public function test_disabling_a_server_removes_its_status_and_unused_arr_connection(): void
    {
        $server = $this->server('Home', 'http://home.test', $this->arr('http://arr.test'));
        IntegrationHealth::record('Home', 'http://home.test', false, 503);
        IntegrationHealth::record('Radarr', 'http://arr.test/api/v3', false, 503);
        $server->update(['is_enabled' => false]);

        $this->assertSame([], IntegrationHealth::all());
        $this->assertEmpty(Cache::get('clubarr:integrations', []));
    }

    public function test_discord_removal_does_not_remove_other_cloud_observations(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(['discord_client_id' => 'client', 'discord_client_secret' => 'secret', 'discord_bot_token' => 'token']);
        IntegrationHealth::record('Discord', 'https://discord.com/api/v10', false, 503);
        IntegrationHealth::record('plex.tv', 'https://plex.tv', false, 503);
        $settings->set(['discord_bot_token' => '']);

        $this->assertSame(['plex.tv'], array_column(IntegrationHealth::all(), 'name'));
    }

    public function test_same_host_and_name_on_different_ports_keep_independent_status_and_cleanup(): void
    {
        $one = $this->server('One', 'http://one.test', $this->arr('http://arr.test:7878'));
        $two = $this->server('Two', 'http://two.test', $this->arr('http://arr.test:7879'));
        IntegrationHealth::record('Radarr', 'http://arr.test:7878/api/v3', false, 503);
        IntegrationHealth::record('Radarr', 'http://arr.test:7879/api/v3', true);

        $rows = collect(IntegrationHealth::all())->keyBy('endpoint');
        $this->assertSame('fail', $rows['http://arr.test:7878']['status']);
        $this->assertSame('ok', $rows['http://arr.test:7879']['status']);
        $this->assertFalse(IntegrationHealth::forgetObserved('Radarr', 'arr.test'), 'A legacy host-only request is ambiguous.');
        $this->assertTrue(IntegrationHealth::forgetObserved('Radarr', 'arr.test', 'http://arr.test:7879'));
        IntegrationHealth::record('Radarr', 'http://arr.test:7879/api/v3', true);
        $one->delete();
        IntegrationHealth::prune();
        $this->assertSame(['http://arr.test:7879'], array_column(IntegrationHealth::all(), 'endpoint'));
        $two->delete();
        $this->assertSame([], IntegrationHealth::all());
    }

    public function test_default_ports_normalize_and_protocol_and_ipv6_are_distinguished(): void
    {
        IntegrationHealth::record('Probe', 'http://EXAMPLE.test/api', false, 503);
        IntegrationHealth::record('Probe', 'http://example.test:80', true);
        IntegrationHealth::record('Probe', 'https://example.test', false, 503);
        IntegrationHealth::record('Probe', 'http://[::1]:8096/api', true);
        $rows = collect(IntegrationHealth::all())->keyBy('endpoint');

        $this->assertCount(3, $rows);
        $this->assertSame('ok', $rows['http://example.test:80']['status']);
        $this->assertSame('fail', $rows['https://example.test:443']['status']);
        $this->assertSame('ok', $rows['http://[::1]:8096']['status']);
    }

    public function test_ambiguous_legacy_cache_entry_is_not_assigned_to_a_new_port(): void
    {
        $legacy = 'clubarr:integration:'.substr(sha1('radarr|arr.test'), 0, 16);
        Cache::put($legacy, ['name' => 'Radarr', 'host' => 'arr.test', 'failing' => true], 3600);
        Cache::put('clubarr:integrations', [$legacy], 3600);
        $this->server('Home', 'http://home.test', $this->arr('http://arr.test:7879'));
        IntegrationHealth::record('Radarr', 'http://arr.test:7879/api/v3', true);
        IntegrationHealth::prune();

        $this->assertNull(Cache::get($legacy));
        $this->assertSame(['http://arr.test:7879'], array_column(IntegrationHealth::all(), 'endpoint'));
        $this->assertSame('ok', IntegrationHealth::all()[0]['status']);
    }

    public function test_forgetting_a_status_removes_its_index_key_and_next_call_records_it_again(): void
    {
        IntegrationHealth::record('Example', 'http://example.test', false, 503);
        $this->assertTrue(IntegrationHealth::forgetObserved('Example', 'example.test'));
        $this->assertEmpty(Cache::get('clubarr:integrations', []));
        IntegrationHealth::record('Example', 'http://example.test', true);

        $this->assertSame('ok', IntegrationHealth::all()[0]['status']);
        $this->assertCount(1, Cache::get('clubarr:integrations'));
    }
}
