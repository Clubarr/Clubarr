<?php

namespace App\Integrations;

use App\MediaServers\ServerHttp;
use App\Models\MediaServer;
use App\Services\SiteSettings;
use InvalidArgumentException;

/** Shared entry point for configured integrations; keeps provider-specific APIs in their adapters. */
final class IntegrationEngine
{
    /** Server-side only. Never serialize the returned key into a page or log.
     *
     * @return array{url: string, key: string}|null
     */
    public static function credentials(IntegrationProvider $provider): ?array
    {
        $id = $provider->value;
        if (! array_key_exists($id, IntegrationProvider::globalApiOptions())) {
            return null;
        }
        $settings = app(SiteSettings::class);
        $url = (string) $settings->get($id.'_url');
        $key = (string) $settings->get($id.'_api_key');

        return $url !== '' && $key !== '' ? ['url' => $url, 'key' => $key] : null;
    }

    /** Test credentials without saving them or performing a remote mutation. */
    public static function testGlobal(IntegrationProvider $provider, string $url, string $key): IntegrationProbeResult
    {
        if ($provider === IntegrationProvider::Tracearr) {
            (new Tracearr($url, $key))->servers();

            return new IntegrationProbeResult($provider, $provider->label());
        }
        $version = match ($provider) {
            IntegrationProvider::Tautulli => (new Tautulli($url, $key))->version(),
            IntegrationProvider::Seerr => (new Seerr($url, $key))->version(),
            IntegrationProvider::Sonarr, IntegrationProvider::Radarr => (new ServerHttp($url, ['X-Api-Key' => $key], $provider->value))->json('GET', '/api/v3/system/status')['version'] ?? null,
            default => throw new InvalidArgumentException('Not a global URL/key integration.'),
        };

        return new IntegrationProbeResult($provider, $provider->label(), is_string($version) && trim($version) !== '' && $version !== '?' ? $version : null);
    }

    /** Reuse the same media driver for the probe and optional library count. */
    public static function testMedia(MediaServer $server, bool $includeLibraries = false): IntegrationProbeResult
    {
        $driver = $server->driver();
        $info = $driver->test();

        return new IntegrationProbeResult(IntegrationProvider::from($server->type->value), $info->name, $info->version, $includeLibraries ? count($driver->libraries()) : null);
    }

    /** Checks the bot token only, not OAuth or guild/role permissions. */
    public static function testDiscord(Discord $discord): IntegrationProbeResult
    {
        return new IntegrationProbeResult(IntegrationProvider::Discord, $discord->botName());
    }
}
