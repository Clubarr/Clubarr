<?php

namespace App\Services\Health;

use App\Integrations\IntegrationEngine;
use App\Integrations\IntegrationProvider;
use App\Logging\RedactSecrets;
use App\Models\MediaServer;
use App\Services\SiteSettings;
use Illuminate\Contracts\Cache\LockTimeoutException;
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

    private const RECORD_ATTEMPTS = 3;

    /** @return array{host: string, endpoint: string}|null */
    private static function address(string $base): ?array
    {
        $parts = parse_url(trim($base));
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return ['host' => $host, 'endpoint' => $scheme.'://'.$host.':'.$port];
    }

    private static function key(string $name, string $endpoint): string
    {
        return 'clubarr:integration:v2:'.hash('sha256', mb_strtolower($name).'|'.$endpoint);
    }

    private static function keyForBase(string $name, string $base): ?string
    {
        $address = self::address($base);

        return $address === null ? null : self::key($name, $address['endpoint']);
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
            Cache::put(self::INDEX, $keys, now()->addDays(self::KEEP_DAYS));
        }
    }

    public static function record(string $name, string $base, bool $ok, ?int $status = null, ?string $error = null, ?int $latencyMs = null): void
    {
        try {
            $address = self::address($base);
            if ($address === null) {
                return;
            }
            $key = self::key($name, $address['endpoint']);
            $write = function () use ($name, $address, $key, $ok, $status, $error, $latencyMs): void {
                $now = now()->getTimestamp();
                $entry = Cache::get($key);
                $entry = is_array($entry) ? $entry : ['name' => $name] + $address + ['last_success_at' => null, 'last_failure_at' => null, 'last_error' => null, 'last_status' => null, 'failing' => false];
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
                $entry['last_latency_ms'] = $latencyMs;
                Cache::put($key, $entry, now()->addDays(self::KEEP_DAYS));
                // Refresh even when the key was already indexed, so the index
                // cannot expire before an actively observed service.
                self::saveIndex(in_array($key, $index, true) ? $index : [...$index, $key]);
            };
            // A busy shared index is not evidence that the remote call failed.
            // Retry acquisition only; do not retry an uncertain cache write or remote request.
            for ($attempt = 0; $attempt < self::RECORD_ATTEMPTS; $attempt++) {
                try {
                    Cache::lock(self::INDEX.':lock', 30)->block(1, $write);

                    return;
                } catch (LockTimeoutException) {
                    if ($attempt + 1 < self::RECORD_ATTEMPTS) {
                        usleep(random_int(10000, 50000));
                    }
                }
            }
        } catch (Throwable) {
            // Health is a side note: never let it break the call.
        }
    }

    /** Display the normalized origin only, never URL paths, credentials or query values. */
    public static function origin(string $base): ?string
    {
        return self::address($base)['endpoint'] ?? null;
    }

    /** @return array{status: string, last_success_at: ?int, last_failure_at: ?int, last_status: ?int, last_latency_ms: ?int}|null */
    public static function observation(string $name, string $base): ?array
    {
        try {
            $key = self::keyForBase($name, $base);
            $entry = $key === null ? null : Cache::get($key);
            if (! is_array($entry)) {
                return null;
            }

            return [
                'status' => ($entry['failing'] ?? false) ? 'fail' : 'ok',
                'last_success_at' => $entry['last_success_at'] ?? null,
                'last_failure_at' => $entry['last_failure_at'] ?? null,
                'last_status' => $entry['last_status'] ?? null,
                'last_latency_ms' => $entry['last_latency_ms'] ?? null,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** Forget an obsolete endpoint only when no configured service still uses it. */
    public static function forget(string $name, string $base): void
    {
        try {
            $key = self::keyForBase($name, $base);
            if ($key === null) {
                return;
            }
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
        foreach (array_keys(IntegrationProvider::globalApiOptions()) as $provider) {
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
    public static function forgetObserved(string $name, string $host, ?string $endpoint = null): bool
    {
        return Cache::lock(self::INDEX.':lock', 30)->block(1, function () use ($name, $host, $endpoint): bool {
            $matches = [];
            foreach (self::index() as $key) {
                $entry = Cache::get($key);
                if (! is_array($entry) || ($entry['name'] ?? null) !== $name || ($entry['host'] ?? null) !== $host || ! isset($entry['endpoint'])) {
                    continue;
                }
                if ($endpoint === null || $entry['endpoint'] === $endpoint) {
                    $matches[] = $key;
                }
            }

            // Old clients may omit the endpoint only when the host is unambiguous.
            return count($matches) === 1 && self::remove($matches[0]);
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
        $add = static function (string $name, string $base) use (&$keys): void {
            $key = self::keyForBase($name, $base);
            if ($key !== null) {
                $keys[$key] = true;
            }
        };
        foreach (array_keys(IntegrationProvider::globalApiOptions()) as $provider) {
            $url = (string) $settings->get($provider.'_url');
            if ($url !== '' && (string) $settings->get($provider.'_api_key') !== '') {
                $add($provider, $url);
            }
        }
        if (filled($settings->get('discord_client_id')) && filled($settings->get('discord_client_secret')) && filled($settings->get('discord_bot_token'))) {
            $add('Discord', 'https://discord.com');
        }
        foreach (MediaServer::query()->where('is_enabled', true)->get(['name', 'url', 'request_settings']) as $server) {
            $add($server->name, $server->url);
            foreach (['movie' => 'Radarr', 'tv' => 'Sonarr'] as $type => $name) {
                $connection = IntegrationEngine::arrConnection($server, $type) ?? [];
                $url = (string) ($connection['url'] ?? '');
                if ($url !== '' && ! empty($connection['key']) && ! empty($connection['profile']) && ! empty($connection['root'])) {
                    $add($name, $url);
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
                $index = self::index();
                if ($index === []) {
                    return 0;
                }
                $configured = null;
                $kept = [];
                foreach ($index as $key) {
                    $entry = Cache::get($key);
                    if (! is_array($entry)) {
                        continue;
                    }
                    // Old observations did not retain the port. Never guess which
                    // endpoint they belonged to; fresh calls repopulate v2 entries.
                    if (! isset($entry['endpoint'])) {
                        Cache::forget($key);

                        continue;
                    }
                    $name = mb_strtolower((string) ($entry['name'] ?? ''));
                    if (in_array($name, [...array_keys(IntegrationProvider::globalApiOptions()), 'discord'], true)) {
                        $configured ??= self::configuredKeys();
                        if (! isset($configured[$key])) {
                            Cache::forget($key);

                            continue;
                        }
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

    /** @return list<array{name: string, host: string, endpoint: string, status: string, last_success_at: ?int, last_failure_at: ?int, last_status: ?int, last_error: ?string, last_latency_ms?: ?int}> */
    public static function all(): array
    {
        $rows = [];
        foreach (self::index() as $key) {
            $entry = Cache::get($key);
            if (! is_array($entry) || ! isset($entry['endpoint'])) {
                continue;
            }
            $failing = (bool) ($entry['failing'] ?? false);
            unset($entry['failing']);
            $rows[] = ['status' => $failing ? 'fail' : 'ok'] + $entry;
        }
        usort($rows, fn ($a, $b) => [$a['status'] === 'ok', $a['name'], $a['endpoint']] <=> [$b['status'] === 'ok', $b['name'], $b['endpoint']]);

        return $rows;
    }
}
