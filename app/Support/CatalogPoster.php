<?php

namespace App\Support;

final class CatalogPoster
{
    /** @return array{source: string, file: string}|null */
    public static function fromArr(mixed $images): ?array
    {
        if (! is_array($images)) {
            return null;
        }

        foreach ($images as $image) {
            if (! is_array($image) || ($image['coverType'] ?? null) !== 'poster') {
                continue;
            }

            foreach ([$image['remoteUrl'] ?? null, $image['url'] ?? null] as $url) {
                if (! is_string($url)) {
                    continue;
                }
                if (preg_match('~^https://image\.tmdb\.org/t/p/[^/]+/([A-Za-z0-9._-]{5,64}\.(?:jpg|png))$~D', $url, $parts)) {
                    return ['source' => 'tmdb', 'file' => $parts[1]];
                }
                if (preg_match('~^https://artworks\.thetvdb\.com/banners/((?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.(?:jpg|png))$~D', $url, $parts)
                    && strlen($parts[1]) <= 220) {
                    return ['source' => 'tvdb', 'file' => $parts[1]];
                }
            }
        }

        return null;
    }

    public static function url(?array $poster): ?string
    {
        return match ($poster['source'] ?? null) {
            'tmdb', 'tvdb' => route('filament.app.'.$poster['source'], ['file' => $poster['file']]),
            default => null,
        };
    }
}
