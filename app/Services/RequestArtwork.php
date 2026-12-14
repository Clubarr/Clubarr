<?php

namespace App\Services;

use App\Integrations\ArrRequests;
use App\Integrations\IntegrationEngine;
use App\Integrations\Seerr;
use App\Models\MediaServer;
use App\Support\CatalogPoster;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Public catalogue metadata only, never raw integration URLs or credentials.
 * Artwork is optional: concurrent cache misses must not block member pages.
 */
final class RequestArtwork
{
    private const EMPTY = ['poster' => null, 'year' => null, 'title' => null];

    private const FRESH_SECONDS = 86400;

    private const STALE_SECONDS = 604800;

    private const MISSING_SECONDS = 300;

    private const OUTAGE_SECONDS = 60;

    /** @return array{poster: ?string, year: ?int, title: ?string} */
    public function get(string $type, int $id, ?MediaServer $server = null, bool $direct = false): array
    {
        if ($id < 1 || ($source = $this->sourceKey($type, $server, $direct)) === null) {
            return self::EMPTY;
        }
        $key = $source.':'.$type.':'.$id;

        try {
            $cached = $this->cachedOrCoolingDown($key, $source);
            if ($cached !== null) {
                return $cached;
            }

            $stale = Cache::get($key.':stale', self::EMPTY);
            // Two Arr reads, each with up to three HTTP attempts. Never wait for another worker.
            $lock = Cache::lock($key.':lock', $this->lockSeconds());
            if (! $lock->get()) {
                return $stale;
            }
            try {
                // A worker might have finished after the first cache read.
                $cached = $this->cachedOrCoolingDown($key, $source);
                if ($cached !== null) {
                    return $cached;
                }
                $stale = Cache::get($key.':stale', self::EMPTY);

                try {
                    if ($direct && $server !== null) {
                        $meta = ArrRequests::forServer($server, $type)?->find($id)['metadata'] ?? null;
                        $result = $meta === null ? self::EMPTY : $this->arrArtwork($meta);
                    } else {
                        $meta = Seerr::fromSettings()?->title($type, $id);
                        $result = $meta === null ? self::EMPTY : $this->seerrArtwork($meta);
                    }
                } catch (Throwable) {
                    // Distinct cold titles must not each hit an integration that just failed.
                    Cache::put($source.':unavailable', true, self::OUTAGE_SECONDS);

                    return $stale;
                }

                $this->store($key, $result);

                return $result;
            } finally {
                $lock->release();
            }
        } catch (Throwable) {
            // Cache unavailability must not cause an unbounded burst of remote requests.
            return self::EMPTY;
        }
    }

    /**
     * Read previously fetched metadata without any integration request.
     *
     * @return array{poster: ?string, year: ?int, title: ?string}
     */
    public function cached(string $type, int $id): array
    {
        if ($id < 1 || ($source = $this->sourceKey($type, null, false)) === null) {
            return self::EMPTY;
        }
        $key = $source.':'.$type.':'.$id;
        try {
            return Cache::get($key) ?? Cache::get($key.':stale', self::EMPTY);
        } catch (Throwable) {
            return self::EMPTY;
        }
    }

    /** @param array<string, mixed> $row */
    public function primeSeerr(array $row): void
    {
        $type = (string) ($row['type'] ?? '');
        $id = (int) ($row['tmdb'] ?? 0);
        $source = $this->sourceKey($type, null, false);
        if ($id > 0 && $source !== null) {
            $this->prime($source.':'.$type.':'.$id, $this->seerrArtwork($row));
        }
    }

    /** @param array<string, mixed> $metadata */
    public function primeArr(MediaServer $server, string $type, array $metadata): void
    {
        $id = (int) ($metadata[$type === 'movie' ? 'tmdbId' : 'tvdbId'] ?? 0);
        $source = $this->sourceKey($type, $server, true);
        if ($id > 0 && $source !== null) {
            $this->prime($source.':'.$type.':'.$id, $this->arrArtwork($metadata));
        }
    }

    /** Cache scope includes the configured source; never mix provider IDs or retain secrets in cache keys. */
    private function sourceKey(string $type, ?MediaServer $server, bool $direct): ?string
    {
        if (! in_array($type, ['movie', 'tv'], true)) {
            return null;
        }
        if ($direct) {
            if ($server === null || ! $server->is_enabled) {
                return null;
            }
            $settings = IntegrationEngine::arrConnection($server, $type);
            if (! is_array($settings) || empty($settings['profile']) || empty($settings['root'])) {
                return null;
            }
            $url = (string) ($settings['url'] ?? '');
            $token = (string) ($settings['key'] ?? '');
            $identity = ['arr', $server->id, $type];
        } else {
            $settings = app(SiteSettings::class);
            $url = (string) $settings->get('seerr_url');
            $token = (string) $settings->get('seerr_api_key');
            $identity = ['seerr'];
        }
        if ($url === '' || $token === '') {
            return null;
        }

        return 'clubarr:request-artwork:v2:'.hash_hmac('sha256', serialize([...$identity, rtrim(trim($url), '/'), $token]), (string) config('app.key'));
    }

    /**
     * A shared cache read is not pure: another worker may populate the title
     * or open the source cooldown between the checks around lock acquisition.
     *
     * @phpstan-impure
     *
     * @return array{poster: ?string, year: ?int, title: ?string}|null
     */
    private function cachedOrCoolingDown(string $key, string $source): ?array
    {
        $fresh = Cache::get($key);
        if (is_array($fresh)) {
            return $fresh;
        }

        return Cache::get($source.':unavailable') ? Cache::get($key.':stale', self::EMPTY) : null;
    }

    private function lockSeconds(): int
    {
        return max(120, 6 * (int) config('clubarr.http_timeout', 15) + 10);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{poster: ?string, year: ?int, title: ?string}
     */
    private function arrArtwork(array $metadata): array
    {
        return [
            'poster' => CatalogPoster::url(CatalogPoster::fromArr($metadata['images'] ?? [])),
            'year' => (int) ($metadata['year'] ?? 0) ?: null,
            'title' => mb_substr((string) ($metadata['title'] ?? ''), 0, 250) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{poster: ?string, year: ?int, title: ?string}
     */
    private function seerrArtwork(array $row): array
    {
        $file = ltrim((string) ($row['poster'] ?? ''), '/');

        return [
            'poster' => preg_match('/^[A-Za-z0-9._-]{5,64}\\.(jpg|png)$/D', $file) ? route('filament.app.tmdb', ['file' => $file]) : null,
            'year' => (int) ($row['year'] ?? 0) ?: null,
            'title' => mb_substr((string) ($row['title'] ?? ''), 0, 250) ?: null,
        ];
    }

    /** @param array{poster: ?string, year: ?int, title: ?string} $result */
    private function prime(string $key, array $result): void
    {
        if ($result['poster'] === null) {
            return;
        }
        try {
            if ($this->hasFreshPoster($key)) {
                return;
            }
            $lock = Cache::lock($key.':lock', $this->lockSeconds());
            if (! $lock->get()) {
                return;
            }
            try {
                if (! $this->hasFreshPoster($key)) {
                    $this->store($key, $result);
                }
            } finally {
                $lock->release();
            }
        } catch (Throwable) {
            // Priming is best effort; a cache error must not break search or discovery.
        }
    }

    /**
     * Cache contents can change between the checks before and after the lock.
     *
     * @phpstan-impure
     */
    private function hasFreshPoster(string $key): bool
    {
        $cached = Cache::get($key);

        return is_array($cached) && isset($cached['poster']);
    }

    /** @param array{poster: ?string, year: ?int, title: ?string} $result */
    private function store(string $key, array $result): void
    {
        if ($result['poster'] !== null) {
            Cache::put($key.':stale', $result, self::STALE_SECONDS);
            Cache::put($key, $result, self::FRESH_SECONDS);
        } else {
            Cache::forget($key.':stale');
            Cache::put($key, $result, self::MISSING_SECONDS);
        }
    }
}
