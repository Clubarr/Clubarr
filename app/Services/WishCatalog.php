<?php

namespace App\Services;

use App\Integrations\ArrRequests;
use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use App\Models\User;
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
                'poster' => $this->poster($row['images'] ?? []),
            ];
            $key = bin2hex(random_bytes(16));
            Cache::put('clubarr:wish-title:'.$member->id.':'.$key, $metadata, now()->addMinutes(30));
            $results[] = [
                'key' => $key, 'title' => $title, 'year' => $metadata['year'], 'poster' => self::posterUrl($metadata['poster']),
            ];
        }

        return $results;
    }

    public function selected(User $member, string $key): ?array
    {
        return Cache::get('clubarr:wish-title:'.$member->id.':'.$key);
    }

    private function poster(array $images): ?array
    {
        foreach (array_filter($images, 'is_array') as $image) {
            if (($image['coverType'] ?? null) !== 'poster') {
                continue;
            }
            $url = (string) ($image['remoteUrl'] ?? $image['url'] ?? '');
            if (preg_match('~^https://image\.tmdb\.org/t/p/[^/]+/([A-Za-z0-9._-]{5,64}\.(?:jpg|png))$~D', $url, $parts)) {
                return ['source' => 'tmdb', 'file' => $parts[1]];
            }
            if (preg_match('~^https://artworks\.thetvdb\.com/banners/((?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.(?:jpg|png))$~D', $url, $parts)) {
                return ['source' => 'tvdb', 'file' => $parts[1]];
            }
        }

        return null;
    }

    public static function posterUrl(?array $poster): ?string
    {
        return match ($poster['source'] ?? null) {
            'tmdb', 'tvdb' => route('filament.app.'.$poster['source'], ['file' => $poster['file']]),
            default => null,
        };
    }
}
