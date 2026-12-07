<?php

namespace App\Services\Health;

use App\Logging\RedactSecrets;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The last success and the last failure of each outside service Clubarr
 * talks to (media servers, plex.tv, Seerr, Radarr, Sonarr, Tracearr,
 * Tautulli, Discord), as seen by ServerHttp on every call. Kept in the
 * cache for a week after the last call; a success is written at most once a
 * minute, a failure always. Recording never makes a call fail.
 */
final class IntegrationHealth
{
    private const INDEX = 'clubarr:integrations';

    private const KEEP_DAYS = 7;

    public static function record(string $name, string $base, bool $ok, ?int $status = null, ?string $error = null): void
    {
        try {
            $host = (string) (parse_url($base, PHP_URL_HOST) ?: $base);
            $key = 'clubarr:integration:'.substr(sha1(mb_strtolower($name).'|'.$host), 0, 16);
            $now = now()->getTimestamp();
            $entry = Cache::get($key);
            $entry = is_array($entry) ? $entry : ['name' => $name, 'host' => $host, 'last_success_at' => null, 'last_failure_at' => null, 'last_error' => null, 'last_status' => null, 'failing' => false];
            if ($ok) {
                if (! ($entry['failing'] ?? false) && ($entry['last_success_at'] ?? 0) > $now - 60) {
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
            $index = Cache::get(self::INDEX, []);
            if (! is_array($index) || ! in_array($key, $index, true)) {
                Cache::put(self::INDEX, array_values(array_unique([...(is_array($index) ? $index : []), $key])), now()->addDays(self::KEEP_DAYS));
            }
        } catch (Throwable) {
            // Health is a side note: never let it break the call.
        }
    }

    /** Forget an obsolete endpoint without touching historical status events. */
    public static function forget(string $name, string $base): void
    {
        try {
            $host = (string) (parse_url($base, PHP_URL_HOST) ?: $base);
            $key = 'clubarr:integration:'.substr(sha1(mb_strtolower($name).'|'.$host), 0, 16);
            Cache::forget($key);
        } catch (Throwable) {
            // Health bookkeeping must not prevent updating a server.
        }
    }

    /** Remove only a selected, observed service. A new call will record its real status again. */
    public static function forgetObserved(string $name, string $host): bool
    {
        $key = 'clubarr:integration:'.substr(sha1(mb_strtolower($name).'|'.$host), 0, 16);
        $entry = Cache::get($key);
        if (! is_array($entry) || ($entry['name'] ?? null) !== $name || ($entry['host'] ?? null) !== $host) {
            return false;
        }

        return Cache::forget($key);
    }

    /** @return list<array{name: string, host: string, status: string, last_success_at: ?int, last_failure_at: ?int, last_status: ?int, last_error: ?string}> */
    public static function all(): array
    {
        $rows = [];
        foreach ((array) Cache::get(self::INDEX, []) as $key) {
            $entry = Cache::get((string) $key);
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
