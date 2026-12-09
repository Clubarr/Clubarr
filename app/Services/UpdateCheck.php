<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Once a day: is there a newer Clubarr release on GitHub? Only the public
 * releases list is read; nothing about this installation is sent. Can be
 * turned off under Settings → General.
 */
class UpdateCheck
{
    /** The public releases list of config('clubarr.repository'). */
    public static function releasesUrl(): string
    {
        return 'https://api.github.com/repos/'.config('clubarr.repository').'/releases?per_page=20';
    }

    public static function releasesPage(): string
    {
        return 'https://github.com/'.config('clubarr.repository').'/releases';
    }

    /** The newest release when it is newer than this one: [version, url], else null. */
    public static function available(): ?array
    {
        $s = app(SiteSettings::class);
        $latest = (string) $s->get('internal_latest_version');

        return $latest !== '' && version_compare($latest, (string) config('clubarr.version'), '>')
            ? ['version' => $latest, 'url' => (string) $s->get('internal_latest_url')] : null;
    }

    public function run(): ?array
    {
        $s = app(SiteSettings::class);
        if ($s->get('update_check') === '0') {
            return null;
        }
        try {
            $response = Http::timeout(10)->withoutRedirecting()->acceptJson()->get(self::releasesUrl());
        } catch (Throwable $e) {
            Log::info('Clubarr: update check failed: '.class_basename($e));

            return null;
        }
        // A redirect (a renamed repository) or an error is not "no new version": say so in the log.
        if (! $response->successful()) {
            Log::warning('Clubarr: update check got HTTP '.$response->status().' from GitHub; no new version is known.');

            return null;
        }
        $releases = $response->json();
        $newest = null;
        // A stable installation is offered stable releases only; a beta/RC one also sees newer prereleases.
        $stable = ! str_contains((string) config('clubarr.version'), '-');
        foreach (is_array($releases) ? $releases : [] as $release) {
            $version = ltrim((string) ($release['tag_name'] ?? ''), 'vV');
            if (! is_array($release) || ! empty($release['draft']) || ! preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', $version)) {
                continue;
            }
            if ($stable && (str_contains($version, '-') || ! empty($release['prerelease']))) {
                continue;
            }
            if ($newest === null || version_compare($version, $newest['version'], '>')) {
                $url = (string) ($release['html_url'] ?? '');
                $newest = ['version' => $version, 'url' => str_starts_with($url, self::releasesPage().'/') ? $url : self::releasesPage()];
            }
        }
        if ($newest === null || $newest['version'] === $s->get('internal_latest_version')) {
            return self::available();
        }
        $s->set(['internal_latest_version' => $newest['version'], 'internal_latest_url' => $newest['url']]);
        if (version_compare($newest['version'], (string) config('clubarr.version'), '>')) {
            Audit::log('clubarr.new_version', null, $newest);
        }

        return self::available();
    }
}
