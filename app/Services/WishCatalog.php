<?php

namespace App\Services;

use App\Integrations\ArrRequests;
use App\MediaServers\MediaServerException;
use App\Models\User;
use App\Support\CatalogPoster;
use Illuminate\Support\Facades\Cache;

final class WishCatalog
{
    /** @return array{movie: ?ArrRequests, tv: ?ArrRequests} */
    public function sources(): array
    {
        $sources = ['movie' => null, 'tv' => null];
        foreach (app(DirectRequests::class)->sharedSources() as $type => $server) {
            $sources[$type] = ArrRequests::forServer($server, $type);
        }

        return $sources;
    }

    /** @return list<array{key: string, title: string, year: ?int, poster: ?string, requestUrl: ?string}> */
    public function lookup(User $member, string $type, string $query): array
    {
        $source = $this->sources()[$type];
        if ($source === null) {
            throw new MediaServerException(__('No catalogue is configured for this type.'));
        }

        $results = [];
        $requests = app(Requests::class);
        $canRequest = $member->hasActiveAccess() && $requests->availableFor($member) && $requests->remaining($member) !== 0;
        $usesSeerr = $requests->usesSeerr();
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
                'requestUrl' => $canRequest ? self::requestUrl($title, $metadata, $usesSeerr) : null,
            ];
        }

        return $results;
    }

    public static function requestUrl(string $title, ?array $metadata, bool $usesSeerr): string
    {
        $type = $metadata['type'] ?? null;
        $id = $usesSeerr && $type === 'tv' ? null : ($metadata['id'] ?? null);

        return route('filament.app.studio.requests', array_filter(['search' => mb_substr($title, 0, 100), 'type' => $type, 'titleId' => $id]));
    }

    public function selected(User $member, string $key): ?array
    {
        return Cache::get('clubarr:wish-title:'.$member->id.':'.$key);
    }
}
