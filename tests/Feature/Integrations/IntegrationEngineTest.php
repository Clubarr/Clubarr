<?php

namespace Tests\Feature\Integrations;

use App\Enums\ServerType;
use App\Integrations\IntegrationEngine;
use App\Integrations\IntegrationProvider;
use App\Integrations\Tautulli;
use App\MediaServers\MediaServerException;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class IntegrationEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogue_contains_all_builtin_providers_and_preserves_media_driver_types(): void
    {
        $this->assertEqualsCanonicalizing(
            ['plex', 'jellyfin', 'emby', 'silo', 'seerr', 'sonarr', 'radarr', 'tracearr', 'tautulli', 'discord'],
            array_column(IntegrationProvider::cases(), 'value'),
        );
        foreach (ServerType::cases() as $type) {
            $this->assertSame($type, IntegrationProvider::from($type->value)->mediaType());
        }
        $this->assertNull(IntegrationProvider::Discord->mediaType());
        $this->assertSame(['tracearr', 'tautulli', 'seerr', 'sonarr', 'radarr'], array_keys(IntegrationProvider::globalApiOptions()));
    }

    public function test_global_credentials_require_both_settings_and_are_not_used_for_media_or_discord(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(['seerr_url' => 'http://seerr.test:5055']);
        $this->assertNull(IntegrationEngine::credentials(IntegrationProvider::Seerr));
        $settings->set(['seerr_api_key' => 'test-key']);
        $this->assertSame(['url' => 'http://seerr.test:5055', 'key' => 'test-key'], IntegrationEngine::credentials(IntegrationProvider::Seerr));
        $this->assertNull(IntegrationEngine::credentials(IntegrationProvider::Plex));
        $this->assertNull(IntegrationEngine::credentials(IntegrationProvider::Discord));
        $settings->set(['seerr_api_key' => '']);
        $this->assertNull(IntegrationEngine::credentials(IntegrationProvider::Seerr));
    }

    public function test_shared_global_probe_uses_existing_provider_contracts(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'tracearr.test/api/v2/public/servers' => Http::response(['data' => []]),
            'tautulli.test/api/v2*' => Http::response(['response' => ['result' => 'success', 'data' => ['tautulli_version' => '2']]]),
            'seerr.test/api/v1/settings/main' => Http::response([]),
            'seerr.test/api/v1/status' => Http::response(['version' => '1']),
            'sonarr.test/api/v3/system/status' => Http::response(['appName' => 'Sonarr', 'version' => '4']),
            'radarr.test/api/v3/system/status' => Http::response(['appName' => 'Radarr', 'version' => '5']),
        ]);

        foreach (array_keys(IntegrationProvider::globalApiOptions()) as $id) {
            IntegrationEngine::testGlobal(IntegrationProvider::from($id), 'http://'.$id.'.test', 'test-key');
        }

        Http::assertSentCount(6);
        Http::assertSent(fn ($request) => $request->url() === 'http://tracearr.test/api/v2/public/servers' && $request->hasHeader('Authorization', 'Bearer test-key'));
        Http::assertSent(fn ($request) => $request->url() === 'http://radarr.test/api/v3/system/status' && $request->hasHeader('X-Api-Key', 'test-key'));
    }

    public function test_arr_probe_rejects_the_wrong_provider_even_when_http_succeeds(): void
    {
        Http::fake(['arr.test/*' => Http::response(['appName' => 'Radarr', 'version' => '5'])]);

        $this->expectException(MediaServerException::class);
        IntegrationEngine::testGlobal(IntegrationProvider::Sonarr, 'http://arr.test', 'test-key');
    }

    public function test_tautulli_termination_is_never_retried_even_though_its_api_uses_get(): void
    {
        Sleep::fake();
        Http::fake(['tautulli.test/*' => Http::response('', 503)]);

        $this->expectException(MediaServerException::class);
        try {
            (new Tautulli('http://tautulli.test', 'test-key'))->terminate('session-1', 'Stopped');
        } finally {
            Http::assertSentCount(1);
            Sleep::assertNeverSlept();
        }
    }

    public function test_tautulli_read_still_retries_transient_failures(): void
    {
        Sleep::fake();
        Http::fake(['tautulli.test/*' => Http::sequence()->push('', 503)->push(['response' => ['result' => 'success', 'data' => ['tautulli_version' => '2']]])]);

        $this->assertSame('2', (new Tautulli('http://tautulli.test', 'test-key'))->version());
        Http::assertSentCount(2);
    }
}
