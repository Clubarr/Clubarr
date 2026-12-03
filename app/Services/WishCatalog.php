<?php

namespace App\Services;

use App\Integrations\ArrRequests;
use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use App\Models\User;
use App\Support\CatalogPoster;
use Illuminate\Support\Facades\Cache;

final class WishCatalog
{
    /** @return array{movie: ?ArrRequests, tv: ?ArrRequests} */
    public function sources(): array
    {
        $sources = ['movie' => null, 'tv' => null];
        foreach (MediaServer::query()->where('is_enabled', true)->whereNotNull('request_settings')->orderBy('id')->get() as $server) {
            foreach (array_keys($sources) as $type) {
                $sources[$type] ??= ArrRequests::forServer($server, $type);
            }
        }

        return $sources;
    }

    /** @return list<array{key: string, title: string, year: ?int, poster: ?string}> */
    public function lookup(User $member, string $type, string $query): array
    {
        $source = $this->sources()[$type];
        if ($source === null) {
            throw new MediaServerException(__('No catalogue is configured for this type.'));
        }

        $results = [];
        foreach (array_slice($source->search($query), 0, 12) as $row) {
            $title = mb_substr(trim((string) ($row['title'] ?? '')), 0, 150);
            if ($title === '') {
                continue;
            }

            $id = $source->titleId($row);
            $year = (int) ($row['year'] ?? 0);
            $metadata = [
                'type' => $type, 'provider' => $type === 'movie' ? 'tmdb' : 'tvdb', 'id' => $id,
                'title' => $title, 'year' => $year > 0 ? $year : null,
                'poster' => CatalogPoster::fromArr($row['images'] ?? []),
            ];
            $key = bin2hex(random_bytes(16));
            Cache::put('clubarr:wish-title:'.$member->id.':'.$key, $metadata, now()->addMinutes(30));
            $results[] = [
                'key' => $key, 'title' => $title, 'year' => $metadata['year'], 'poster' => CatalogPoster::url($metadata['poster']),
            ];
        }

        return $results;
    }

    public function selected(User $member, string $key): ?array
    {
        return Cache::get('clubarr:wish-title:'.$member->id.':'.$key);
    }
}
