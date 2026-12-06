<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Posters fetched from media servers, Tracearr, TMDB and TVDB, kept in the
 * cache so they are fetched once. A poster is kept for $ttl; a poster that
 * could not be fetched only for an hour, so a passing failure doesn't hide it
 * for days. clubarr:prune-cache removes what expired and keeps all posters
 * together under clubarr.poster_cache_mb (oldest first).
 */
final class PosterCache
{
    /** Seconds a failed fetch is remembered. */
    public const MISS_TTL = 3600;

    /** Cache keys of posters all contain this (and nothing else does). */
    public const MARK = 'poster:';

    /**
     * @param  Closure(): (array{type: string, body: string}|null)  $fetch
     * @return array{type: string, body: string}|null
     */
    public static function remember(string $key, int $ttl, Closure $fetch): ?array
    {
        $stored = Cache::get($key);
        if ($stored === null) {
            $found = $fetch();
            $stored = $found !== null ? ['type' => $found['type'], 'body' => base64_encode($found['body'])] : false;
            Cache::put($key, $stored, $stored === false ? self::MISS_TTL : $ttl);
        }

        return is_array($stored) ? ['type' => $stored['type'], 'body' => (string) base64_decode($stored['body'])] : null;
    }

    /**
     * With the database cache: removes expired entries (Laravel's database store only does that when an
     * expired key is read again) and the oldest posters over the size limit.
     *
     * @return array{expired: int, posters: int}
     */
    public static function prune(): array
    {
        if (config('cache.default') !== 'database') {
            return ['expired' => 0, 'posters' => 0];
        }
        $store = config('cache.stores.database');
        $connection = DB::connection($store['connection'] ?? null);
        $table = (string) ($store['table'] ?? 'cache');
        $now = now()->getTimestamp();
        $expired = $connection->table($table)->where('expiration', '<=', $now)->delete();
        $locks = (string) ($store['lock_table'] ?? $table.'_locks');
        if ($connection->getSchemaBuilder()->hasTable($locks)) {
            $expired += $connection->table($locks)->where('expiration', '<=', $now)->delete();
        }

        $limit = max(1, (int) config('clubarr.poster_cache_mb', 200)) * 1024 * 1024;
        $pattern = '%'.self::MARK.'%';
        $total = (int) $connection->table($table)->where('key', 'like', $pattern)->sum($connection->raw('LENGTH(value)'));
        $removed = 0;
        while ($total > $limit) {
            $oldest = $connection->table($table)->where('key', 'like', $pattern)->orderBy('expiration')->limit(100)
                ->get(['key', $connection->raw('LENGTH(value) AS size')]);
            if ($oldest->isEmpty()) {
                break;
            }
            foreach ($oldest as $row) {
                if ($total <= $limit) {
                    break;
                }
                $connection->table($table)->where('key', $row->key)->delete();
                $total -= (int) $row->size;
                $removed++;
            }
        }

        return ['expired' => $expired, 'posters' => $removed];
    }
}
