<?php

namespace App\Services\Health;

use App\Logging\RedactSecrets;
use App\Models\MediaServer;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Last observed success and failure of outside services. Observations expire
 * after seven days; successes are throttled to one write per minute.
 * Health bookkeeping must never make an integration call fail.
 */
final class IntegrationHealth
{
    private const INDEX = 'clubarr:integrations';

    private const KEEP_DAYS = 7;

    private const PROVIDERS = ['tracearr', 'tautulli', 'seerr', 'sonarr', 'radarr'];

    private static function host(string $base): string
    {
        return (string) (parse_url($base, PHP_URL_HOST) ?: $base);
    }

    private static function key(string $name, string $host): string
    {
        return 'clubarr:integration:'.substr(sha1(mb_strtolower($name).'|'.$host), 0, 16);
    }

    /** @return list<string> */
    private static function index(): array
    {
        $index = Cache::get(self::INDEX, []);

        return is_array($index) ? array_values(array_unique(array_filter($index, fn ($key) => is_string($key) && str_starts_with($key, 'clubarr:integration:')))) : [];
    }

    /** @param list<string> $keys */
    private static function saveIndex(array $keys): void
    {
        if ($keys === []) {
            Cache::forget(self::INDEX);
        } else {
            Cache::put(self::INDEX, array_values($keys), now()->addDays(self::KEEP_DAYS));
        }
    }

    public static function record(string $name, string $base, bool $ok, ?int $status = null, ?string $error = null): void
    {
        try {
            $host = self::host($base);
            $key = self::key($name, $host);
            Cache::lock(self::INDEX.':lock', 30)->block(1, function () use ($name, $host, $key, $ok, $status, $error): void {
                $now = now()->getTimestamp();
                $entry = Cache::get($key);
                $entry = is_array($entry) ? $entry : ['name' => $name, 'host' => $host, 'last_success_at' => null, 'last_failure_at' => null, 'last_error' => null, 'last_status' => null, 'failing' => false];
                $index = self::index();
                if ($ok) {
                    if (! ($entry['failing'] ?? false) && ($entry['last_success_at'] ?? 0) > $now - 60) {
                        if (! in_array($key, $index, true)) {
                            self::saveIndex([...$index, $key]);
                        }

                        return;
                    }
                    $entry['last_success_at'] = $now;
                    $entry['failing'] = false;
                } else {
                    $entry['failing'] = true;
                    $entry['last_failure_at'] = $now;
                    $entry['last_status'] = $status;
                    $entry['last_error'] = $error === null ? null : mb_substr(RedactSecrets::text($error), 0, 300);
                }
                Cache::put($key, $entry, now()->addDays(self::KEEP_DAYS));
                // Refresh even when the key was already indexed, so the index
                // cannot expire before an actively observed service.
                self::saveIndex(in_array($key, $index, true) ? $index : [...$index, $key]);
            });
        } catch (Throwable) {
            // Health is a side note: never let it break the call.
        }
    }

    /** Forget an obsolete endpoint only when no configured service still uses it. */
    public static function forget(string $name, string $base): void
    {
        try {
            $key = self::key($name, self::host($base));
            Cache::lock(self::INDEX.':lock', 30)->block(1, function () use ($key): void {
                if (isset(self::configuredKeys()[$key])) {
                    return;
                }
                self::remove($key);
            });
        } catch (Throwable) {
            // Health bookkeeping must not prevent updating a server.
        }
    }

    /** @param array<string, string|null> $before */
    public static function settingsChanged(array $before): void
    {
        foreach (self::PROVIDERS as $provider) {
            $old = (string) ($before[$provider.'_url'] ?? '');
            if ($old !== '') {
                self::forget($provider, $old);
            }
        }
        if (! empty($before['discord_client_id']) && ! empty($before['discord_client_secret']) && ! empty($before['discord_bot_token'])) {
            self::forget('Discord', 'https://discord.com');
        }
    }

    /** @param array<string, array<string, mixed>>|null $connections */
    public static function forgetArrConnections(?array $connections): void
    {
        foreach (['movie' => 'Radarr', 'tv' => 'Sonarr'] as $type => $name) {
            $url = (string) ($connections[$type]['url'] ?? '');
            if ($url !== '') {
                self::forget($name, $url);
            }
        }
    }

    /** Remove only a selected, observed service. A new call records its actual status again. */
    public static function forgetObserved(string $name, string $host): bool
    {
        return Cache::lock(self::INDEX.':lock', 30)->block(1, function () use ($name, $host): bool {
            $key = self::key($name, $host);
            $entry = Cache::get($key);
            if (! is_array($entry) || ($entry['name'] ?? null) !== $name || ($entry['host'] ?? null) !== $host) {
                return false;
            }

            return self::remove($key);
        });
    }

    private static function remove(string $key): bool
    {
        $removed = Cache::forget($key);
        self::saveIndex(array_values(array_diff(self::index(), [$key])));

        return $removed;
    }

    /** @return array<string, true> */
    private static function configuredKeys(): array
    {
        $settings = app(SiteSettings::class);
        $keys = [];
        foreach (self::PROVIDERS as $provider) {
            $url = (string) $settings->get($provider.'_url');
            if ($url !== '' && (string) $settings->get($provider.'_api_key') !== '') {
                $keys[self::key($provider, self::host($url))] = true;
            }
        }
        if (filled($settings->get('discord_client_id')) && filled($settings->get('discord_client_secret')) && filled($settings->get('discord_bot_token'))) {
            $keys[self::key('Discord', 'discord.com')] = true;
        }
        foreach (MediaServer::query()->where('is_enabled', true)->get(['name', 'url', 'request_settings']) as $server) {
            $keys[self::key($server->name, self::host($server->url))] = true;
            foreach (['movie' => 'Radarr', 'tv' => 'Sonarr'] as $type => $name) {
                $connection = $server->request_settings[$type] ?? [];
                $url = (string) ($connection['url'] ?? '');
                if ($url !== '' && ! empty($connection['key']) && ! empty($connection['profile']) && ! empty($connection['root'])) {
                    $keys[self::key($name, self::host($url))] = true;
                }
            }
        }

        return $keys;
    }

    /**
     * Hourly maintenance: compact dead index keys and obsolete known providers.
     * Unknown labels and temporary/cloud probes retain their normal expiry:
     * their absence from configuration alone is not proof of removal.
     */
    public static function prune(): int
    {
        try {
            return Cache::lock(self::INDEX.':lock', 30)->block(1, function (): int {
                $configured = self::configuredKeys();
                $index = self::index();
                $kept = [];
                foreach ($index as $key) {
                    $entry = Cache::get($key);
                    if (! is_array($entry)) {
                        continue;
                    }
                    $name = mb_strtolower((string) ($entry['name'] ?? ''));
                    if (in_array($name, [...self::PROVIDERS, 'discord'], true) && ! isset($configured[$key])) {
                        Cache::forget($key);

                        continue;
                    }
                    $kept[] = $key;
                }
                self::saveIndex($kept);

                return count($index) - count($kept);
            });
        } catch (Throwable) {
            // If configuration or cache is unavailable, do not guess which services to forget.
            return 0;
        }
    }

    /** @return list<array{name: string, host: string, status: string, last_success_at: ?int, last_failure_at: ?int, last_status: ?int, last_error: ?string}> */
    public static function all(): array
    {
        $rows = [];
        foreach (self::index() as $key) {
            $entry = Cache::get($key);
            if (! is_array($entry)) {
                continue;
            }
            $failing = (bool) ($entry['failing'] ?? false);
            unset($entry['failing']);
            $rows[] = ['status' => $failing ? 'fail' : 'ok'] + $entry;
        }
        usort($rows, fn ($a, $b) => [$a['status'] === 'ok', $a['name']] <=> [$b['status'] === 'ok', $b['name']]);

        return $rows;
    }
}
