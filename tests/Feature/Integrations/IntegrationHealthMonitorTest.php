<?php

namespace Tests\Feature\Integrations;

use App\Integrations\IntegrationHealthMonitor;
use App\Integrations\IntegrationProvider;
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
