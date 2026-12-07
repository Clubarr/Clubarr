<?php

namespace App\Services;

use App\Integrations\ArrRequests;
use App\Integrations\Seerr;
use App\Models\MediaServer;
use App\Support\CatalogPoster;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Public catalogue metadata only, never raw integration URLs or credentials. */
final class RequestArtwork
{
    /** @return array{poster: ?string, year: ?int, title: ?string} */
    public function get(string $type, int $id, ?MediaServer $server = null, bool $direct = false): array
    {
        $empty = ['poster' => null, 'year' => null, 'title' => null];
        if ($id < 1 || ! in_array($type, ['movie', 'tv'], true) || ($direct && ($server === null || ! $server->is_enabled))) {
            return $empty;
        }

        $key = 'clubarr:request-artwork:'.hash('sha256', $type.'|'.$id.'|'.($direct ? 'arr:'.$server?->id : 'seerr'));
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            if ($direct && $server !== null) {
                $meta = ArrRequests::forServer($server, $type)?->find($id)['metadata'] ?? null;
                $result = $meta === null ? $empty : [
                    'poster' => CatalogPoster::url(CatalogPoster::fromArr($meta['images'] ?? [])),
                    'year' => (int) ($meta['year'] ?? 0) ?: null,
                    'title' => (string) ($meta['title'] ?? '') ?: null,
                ];
            } else {
                $meta = Seerr::fromSettings()?->title($type, $id);
                $file = ltrim((string) ($meta['poster'] ?? ''), '/');
                $result = $meta === null ? $empty : [
                    'poster' => preg_match('/^[A-Za-z0-9._-]{5,64}\\.(jpg|png)$/D', $file) ? route('filament.app.tmdb', ['file' => $file]) : null,
                    'year' => $meta['year'],
                    'title' => $meta['title'],
                ];
            }
        } catch (Throwable) {
            $result = $empty;
        }

        Cache::put($key, $result, $result['poster'] === null ? 300 : 86400);

        return $result;
    }
}
