<?php

namespace Tests\Feature\Integrations;

use App\Integrations\Discord;
use App\Integrations\IntegrationEngine;
use App\Integrations\IntegrationProbeResult;
use App\Integrations\IntegrationProvider;
use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IntegrationContractsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'contract-test-secret';

    public static function providers(): array
    {
        $providers = [];
        foreach (IntegrationProvider::cases() as $provider) {
            $providers[$provider->value] = [$provider];
        }

        return $providers;
    }

    private function probe(IntegrationProvider $provider, bool $libraries = false): IntegrationProbeResult
    {
        $url = 'http://'.$provider->value.'.test';
        $type = $provider->mediaType();
        if ($type !== null) {
            return IntegrationEngine::testMedia(new MediaServer([
                'type' => $type, 'name' => $provider->label(), 'url' => $url, 'api_key' => self::KEY,
            ]), $libraries);
        }
        if ($provider === IntegrationProvider::Discord) {
            return IntegrationEngine::testDiscord(new Discord('1', 'client-secret', self::KEY, '2', '3'));
        }

        return IntegrationEngine::testGlobal($provider, $url, self::KEY);
    }

    public static function successfulProbes(): array
    {
        $key = self::KEY;

        return [
            'plex' => [IntegrationProvider::Plex, [
                'http://plex.test/' => [['MediaContainer' => ['machineIdentifier' => 'machine', 'friendlyName' => 'Plex Home', 'version' => '1.2']], 'X-Plex-Token', $key],
                'https://plex.tv/api/v2/user' => [['username' => 'owner'], 'X-Plex-Token', $key],
            ], 'Plex Home', '1.2'],
            'jellyfin' => [IntegrationProvider::Jellyfin, [
                'http://jellyfin.test/System/Info' => [['Id' => 'jf', 'ServerName' => 'Jellyfin Home', 'Version' => '10.9'], 'X-Emby-Token', $key],
            ], 'Jellyfin Home', '10.9'],
            'emby' => [IntegrationProvider::Emby, [
                'http://emby.test/System/Info' => [['Id' => 'emby', 'ServerName' => 'Emby Home', 'Version' => '4.8'], 'X-Emby-Token', $key],
            ], 'Emby Home', '4.8'],
            'silo' => [IntegrationProvider::Silo, [
                'http://silo.test/api/v2/admin/invitations/capabilities' => [[], 'Authorization', 'Bearer '.$key],
            ], 'Silo', null],
            'seerr' => [IntegrationProvider::Seerr, [
                'http://seerr.test/api/v1/settings/main' => [[], 'X-Api-Key', $key],
                'http://seerr.test/api/v1/status' => [['version' => '1.0'], 'X-Api-Key', $key],
            ], 'Seerr', '1.0'],
            'sonarr' => [IntegrationProvider::Sonarr, [
                'http://sonarr.test/api/v3/system/status' => [['appName' => 'Sonarr', 'version' => '4.0'], 'X-Api-Key', $key],
            ], 'Sonarr', '4.0'],
            'radarr' => [IntegrationProvider::Radarr, [
                'http://radarr.test/api/v3/system/status' => [['appName' => 'Radarr', 'version' => '5.0'], 'X-Api-Key', $key],
            ], 'Radarr', '5.0'],
            'tracearr' => [IntegrationProvider::Tracearr, [
                'http://tracearr.test/api/v2/public/servers' => [['data' => []], 'Authorization', 'Bearer '.$key],
            ], 'Tracearr', null],
            'tautulli' => [IntegrationProvider::Tautulli, [
                'http://tautulli.test/api/v2' => [['response' => ['result' => 'success', 'data' => ['tautulli_version' => '2.0']]], null, $key],
            ], 'Tautulli', '2.0'],
            'discord' => [IntegrationProvider::Discord, [
                'https://discord.com/api/v10/users/@me' => [['id' => '4', 'username' => 'Clubarr Bot'], 'Authorization', 'Bot '.$key],
            ], 'Clubarr Bot', null],
        ];
    }

    #[DataProvider('successfulProbes')]
    public function test_provider_connection_contract(IntegrationProvider $provider, array $fixtures, string $name, ?string $version): void
    {
        $seen = [];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($fixtures, &$seen) {
            $url = explode('?', $request->url(), 2)[0];
            $this->assertArrayHasKey($url, $fixtures);
            $this->assertSame('GET', $request->method());
            [$body, $header, $value] = $fixtures[$url];
            if ($header === null) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $this->assertSame($value, $query['apikey']);
                $this->assertSame('get_tautulli_info', $query['cmd']);
            } else {
                $this->assertTrue($request->hasHeader($header, $value));
                $this->assertStringNotContainsString(self::KEY, $request->url());
            }
            $seen[] = $url;

            return Http::response($body);
        });

        $result = $this->probe($provider);
        $this->assertSame($provider, $result->provider);
        $this->assertSame($name, $result->name);
        $this->assertSame($version, $result->version);
        $this->assertNull($result->libraryCount);
        $this->assertSame(array_keys($fixtures), $seen);
        $this->assertStringNotContainsString(self::KEY, json_encode($result, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('providers')]
    public function test_provider_rejects_bad_credentials_without_retry_or_leaking_key(IntegrationProvider $provider): void
    {
        Http::fake(['*' => Http::response(['message' => self::KEY], 401)]);

        try {
            $this->probe($provider);
            $this->fail('The provider accepted rejected credentials.');
        } catch (MediaServerException $error) {
            $this->assertSame(401, $error->status);
            $this->assertStringNotContainsString(self::KEY, $error->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_media_probe_can_include_the_existing_library_count(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'jellyfin.test/System/Info' => Http::response(['Id' => 'jf']),
            'jellyfin.test/Library/MediaFolders' => Http::response(['Items' => [['Id' => 'movies', 'Name' => 'Movies']]]),
        ]);

        $result = $this->probe(IntegrationProvider::Jellyfin, true);
        $this->assertSame(1, $result->libraryCount);
        $this->assertNull($result->version);
        Http::assertSentCount(2);
    }

    public function test_capability_catalogue_distinguishes_real_adapter_features(): void
    {
        foreach (IntegrationProvider::cases() as $provider) {
            $this->assertContains('connection_test', $provider->capabilities());
            $this->assertSame(array_values(array_unique($provider->capabilities())), $provider->capabilities());
        }
        $this->assertContains('create_users', IntegrationProvider::Jellyfin->capabilities());
        $this->assertContains('create_users', IntegrationProvider::Emby->capabilities());
        $this->assertContains('plex_shares', IntegrationProvider::Plex->capabilities());
        $this->assertNotContains('create_users', IntegrationProvider::Plex->capabilities());
        $this->assertContains('claim_links', IntegrationProvider::Silo->capabilities());
        $this->assertContains('live_sessions', IntegrationProvider::Silo->capabilities());
        $this->assertContains('terminate_sessions', IntegrationProvider::Silo->capabilities()); // Runtime permission and opt-in are tested separately.
        $this->assertContains('watch_history', IntegrationProvider::Silo->capabilities());
        $this->assertContains('request_decisions', IntegrationProvider::Seerr->capabilities());
        $this->assertContains('download_queue', IntegrationProvider::Sonarr->capabilities());
        $this->assertContains('download_queue', IntegrationProvider::Radarr->capabilities());
        $this->assertContains('watch_history', IntegrationProvider::Tracearr->capabilities());
        $this->assertContains('watch_history', IntegrationProvider::Tautulli->capabilities());
        $this->assertContains('member_roles', IntegrationProvider::Discord->capabilities());
        $this->assertNotContains('watch_history', IntegrationProvider::Discord->capabilities());
    }

    public function test_tracearr_probe_rejects_malformed_server_identity(): void
    {
        Http::fake(['tracearr.test/api/v2/public/servers' => Http::response(['data' => [['id' => 1]]])]);

        $this->expectException(MediaServerException::class);
        $this->probe(IntegrationProvider::Tracearr);
    }

    public function test_arr_probe_rejects_missing_provider_identity(): void
    {
        Http::fake(['radarr.test/api/v3/system/status' => Http::response(['version' => '5.0'])]);

        $this->expectException(MediaServerException::class);
        $this->probe(IntegrationProvider::Radarr);
    }

    public function test_missing_global_version_is_not_invented(): void
    {
        Http::fake(['radarr.test/api/v3/system/status' => Http::response(['appName' => 'Radarr'])]);

        $this->assertNull($this->probe(IntegrationProvider::Radarr)->version);
    }
}
