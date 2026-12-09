<?php

namespace Tests\Feature\Integrations;

use App\Integrations\IntegrationHealthMonitor;
use App\Integrations\IntegrationProvider;
use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationHealthMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_idle_configured_services_are_probed_and_identical_connections_share_one_call(): void
    {
        app(SiteSettings::class)->set(['radarr_url' => 'http://arr.test', 'radarr_api_key' => 'good-key']);
        foreach (['Home', 'Silo'] as $name) {
            MediaServer::create(['name' => $name, 'type' => 'silo', 'url' => 'http://'.$name.'.test', 'api_key' => 'media-key',
                'request_settings' => ['movie' => ['url' => 'http://arr.test', 'key' => 'good-key', 'profile' => 1, 'root' => '/movies']]]);
        }
        Http::preventStrayRequests()->fake(['arr.test/api/v3/system/status' => Http::response(['appName' => 'Radarr', 'version' => '5'])]);

        $this->artisan('clubarr:check-integrations')->assertSuccessful();

        Http::assertSentCount(1);
        $observation = IntegrationHealthMonitor::observation(IntegrationProvider::Radarr, 'http://arr.test', 'good-key');
        $this->assertSame('ok', $observation['status']);
        $this->assertNotNull($observation['last_success_at']);
        $this->assertNull(IntegrationHealthMonitor::observation(IntegrationProvider::Radarr, 'http://arr.test', 'other-key'));
    }

    public function test_probe_reports_transitions_once_without_erasing_last_success(): void
    {
        app(SiteSettings::class)->set(['radarr_url' => 'http://arr.test', 'radarr_api_key' => 'key']);
        Http::preventStrayRequests()->fake(['arr.test/api/v3/system/status' => Http::sequence()
            ->push(['appName' => 'Radarr'])->push(['appName' => 'Sonarr'])->push(['appName' => 'Sonarr'])->push(['appName' => 'Radarr'])]);
        $this->artisan('clubarr:check-integrations')->assertSuccessful();
        $success = IntegrationHealthMonitor::observation(IntegrationProvider::Radarr, 'http://arr.test', 'key')['last_success_at'];
        $this->travel(5)->minutes();
        $this->artisan('clubarr:check-integrations')->assertSuccessful();
        $this->assertSame($success, IntegrationHealthMonitor::observation(IntegrationProvider::Radarr, 'http://arr.test', 'key')['last_success_at']);
        $this->artisan('clubarr:check-integrations')->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan('clubarr:check-integrations')->assertSuccessful();
        $this->assertSame(1, AuditLog::query()->where('action', 'integration.health_failed')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'integration.health_recovered')->count());
    }

    public function test_provider_mismatch_is_a_failed_probe_not_a_successful_http_observation(): void
    {
        app(SiteSettings::class)->set(['sonarr_url' => 'http://arr.test', 'sonarr_api_key' => 'key']);
        Http::preventStrayRequests()->fake(['arr.test/api/v3/system/status' => Http::response(['appName' => 'Radarr', 'version' => '5'])]);

        $this->artisan('clubarr:check-integrations')->assertSuccessful();

        $observation = IntegrationHealthMonitor::observation(IntegrationProvider::Sonarr, 'http://arr.test', 'key');
        $this->assertSame('fail', $observation['status']);
        $this->assertNull($observation['last_success_at']);
    }
}
