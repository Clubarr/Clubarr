<?php

namespace App\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Services\SiteSettings;
use App\Services\Theme;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Where plugins come from: the ones shipped with Clubarr, and registries an
 * admin adds (a JSON index anywhere on https, e.g. a file in a GitHub
 * repository; format in docs/plugins/registry.md). No central service and
 * nothing invented: only entries a source really lists, checked, are shown.
 * Registry addresses must be public https (no local or private networks),
 * answers are size and time limited and cached for an hour; downloads must
 * match the index's SHA-256, and a valid publisher signature makes them
 * "verified".
 */
final class Marketplace
{
    public const CATEGORIES = ['integrations', 'automation', 'analytics', 'monitoring', 'notifications', 'requests', 'reports', 'widgets', 'themes', 'languages', 'other'];

    private const MAX_INDEX_BYTES = 2_000_000;

    /** @return list<string> registry URLs the admin added */
    public static function registries(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) app(SiteSettings::class)->get('plugin_registries')))));
    }

    /** A registry address Clubarr will call: https, a public host, no credentials. */
    public static function allowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || strlen($url) > 500) {
            return false;
        }
        $host = (string) $parts['host'];
        if (in_array(strtolower($host), ['localhost'], true) || str_ends_with(strtolower($host), '.local') || str_ends_with(strtolower($host), '.internal')) {
            return false;
        }

        return self::publicIp($host) !== null;
    }

    /** The host's address when every address it has (A and AAAA) is public; null otherwise. */
    public static function publicIp(string $host): ?string
    {
        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host]
            : array_merge(gethostbynamel($host) ?: [], array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));
        foreach ($ips as $ip) {
            if (! self::publicAddress($ip)) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }

    /** Public IPv4 (no private, reserved or CGNAT range), or global unicast IPv6 (2000::/3) without 6to4, Teredo and documentation prefixes. */
    public static function publicAddress(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 4) {
            $cgnat = (ord($bin[0]) === 100 && (ord($bin[1]) & 0xC0) === 64);

            return ! $cgnat && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        $prefix32 = bin2hex(substr($bin, 0, 4));

        return (ord($bin[0]) & 0xE0) === 0x20                           // 2000::/3; leaves out ::1, ::ffff:, 64:ff9b::, fc00::/7, fe80::/10
            && ! str_starts_with($prefix32, '2002')                     // 6to4
            && ! in_array($prefix32, ['20010000', '20010db8'], true)    // Teredo, documentation
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * GET with every hop pinned to the address that was checked: redirects
     * (GitHub releases use them) are followed by hand, at most 3, each
     * target checked and pinned again, so DNS rebinding can't slip in.
     *
     * @param  array<string, mixed>  $options
     */
    private static function safeGet(string $url, array $options, int $timeout): Response
    {
        for ($hop = 0; ; $hop++) {
            if (! self::allowedUrl($url)) {
                throw new InvalidPlugin([__('Only public https addresses can be used.')]);
            }
            $response = Http::timeout($timeout)->withOptions(['allow_redirects' => false] + self::pinned($url) + $options)->get($url);
            $location = $response->redirect() ? (string) $response->header('Location') : '';
            if ($location === '') {
                return $response;
            }
            if ($hop >= 3) {
                throw new InvalidPlugin([__('Too many redirects.')]);
            }
            $base = parse_url($url);
            $url = str_starts_with($location, '/') && ! str_starts_with($location, '//')
                ? 'https://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '').$location : $location;
        }
    }

    /** @return array<string, mixed> Guzzle options that connect only to the address that was checked (no DNS rebinding in between) */
    public static function pinned(string $url): array
    {
        $parts = parse_url($url);
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        $ip = self::publicIp($host);
        if ($ip === null) {
            throw new InvalidPlugin([__('Only public https addresses can be used.')]);
        }

        return filter_var($host, FILTER_VALIDATE_IP) ? [] : ['curl' => [CURLOPT_RESOLVE => [$host.':'.($parts['port'] ?? 443).':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]]];
    }

    /**
     * Every entry from every source, newest version first per entry.
     *
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        $installed = Plugin::query()->get()->keyBy('id');
        $entries = [];
        foreach (glob(base_path('plugins/*/*/plugin.json')) ?: [] as $file) {
            try {
                $m = Manifest::fromFile($file);
            } catch (Throwable) {
                continue;
            }
            if (PluginManager::retired($m->id())) {
                continue;
            }
            $entries[] = $this->decorate(['source' => 'bundled', 'sourceName' => __('Shipped with Clubarr'), 'official' => true, 'id' => $m->id(), 'name' => $m->data['name'],
                'type' => $m->type(), 'description' => $m->data['description'] ?? null, 'author' => $m->data['author'] ?? null,
                'categories' => [match ($m->type()) {
                    'theme' => 'themes', 'language' => 'languages', default => 'other'
                }],
                'homepage' => $m->data['homepage'] ?? null, 'repository' => $m->data['repository'] ?? null,
                'versions' => [['version' => $m->version(), 'clubarr' => $m->data['clubarr'], 'url' => null, 'sha256' => null, 'signature' => null, 'changelog' => null, 'preview' => Theme::preview($m->data)]]], $installed->get($m->id()));
        }
        foreach (self::registries() as $url) {
            $index = $this->index($url);
            foreach ($index['plugins'] as $entry) {
                if (PluginManager::retired($entry['id'])) {
                    continue;
                }
                $entries[] = $this->decorate($entry + ['source' => $url, 'sourceName' => $index['name'], 'official' => false], $installed->get($entry['id']));
            }
        }

        return $entries;
    }

    /** @return array{name: string, plugins: list<array<string, mixed>>, error: string|null} a registry's checked entries (cached an hour) */
    public function index(string $url): array
    {
        return Cache::remember('clubarr:plugin-registry:'.sha1($url), 3600, function () use ($url) {
            try {
                if (! self::allowedUrl($url)) {
                    throw new \RuntimeException(__('Only public https addresses can be registries.'));
                }
                $response = self::safeGet($url, ['headers' => ['Accept' => 'application/json']], 10);
                if (! $response->successful() || strlen($response->body()) > self::MAX_INDEX_BYTES) {
                    throw new \RuntimeException(__('The registry answered :status or sent too much.', ['status' => $response->status()]));
                }
                $data = $response->json();
                if (! is_array($data) || ($data['format'] ?? null) !== 'clubarr-registry' || (int) ($data['version'] ?? 0) !== 1) {
                    throw new \RuntimeException(__('This is not a Clubarr registry (format clubarr-registry, version 1).'));
                }

                return ['name' => mb_substr(is_string($data['name'] ?? null) ? $data['name'] : parse_url($url, PHP_URL_HOST), 0, 80),
                    'plugins' => array_values(array_filter(array_map(fn ($e) => self::entry($e), (array) ($data['plugins'] ?? [])))), 'error' => null];
            } catch (Throwable $e) {
                return ['name' => (string) parse_url($url, PHP_URL_HOST), 'plugins' => [], 'error' => mb_substr($e->getMessage(), 0, 200)];
            }
        });
    }

    /** @return array<string, mixed>|null a registry entry, or null when anything in it is off (it is then left out) */
    private static function entry(mixed $e): ?array
    {
        if (! is_array($e) || ! is_string($e['id'] ?? null) || ! preg_match('#^[a-z0-9][a-z0-9-]{1,40}/[a-z0-9][a-z0-9-]{1,40}$#D', $e['id'])
            || ! is_string($e['name'] ?? null) || mb_strlen($e['name']) > 80 || ! in_array($e['type'] ?? null, Manifest::TYPES, true)) {
            return null;
        }
        $https = fn ($v) => is_string($v) && preg_match('#^https://[^\s]{4,500}$#D', $v) === 1 ? $v : null;
        $versions = [];
        foreach (array_slice((array) ($e['versions'] ?? []), 0, 50) as $v) {
            if (is_array($v) && is_string($v['version'] ?? null) && Semver::valid($v['version']) && is_string($v['clubarr'] ?? null) && Semver::validConstraint($v['clubarr'])
                && $https($v['url'] ?? null) !== null && is_string($v['sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $v['sha256'])) {
                $versions[] = ['version' => $v['version'], 'clubarr' => $v['clubarr'], 'url' => $v['url'], 'sha256' => $v['sha256'],
                    'signature' => is_string($v['signature'] ?? null) ? mb_substr($v['signature'], 0, 200) : null, 'changelog' => is_string($v['changelog'] ?? null) ? mb_substr($v['changelog'], 0, 2000) : null];
            }
        }
        if ($versions === []) {
            return null;
        }
        usort($versions, fn ($a, $b) => Semver::compare($b['version'], $a['version']));

        return ['id' => $e['id'], 'name' => $e['name'], 'type' => $e['type'], 'description' => is_string($e['description'] ?? null) ? mb_substr($e['description'], 0, 500) : null,
            'author' => is_string($e['author'] ?? null) ? mb_substr($e['author'], 0, 120) : null,
            'categories' => array_values(array_intersect((array) ($e['categories'] ?? []), self::CATEGORIES)) ?: ['other'],
            'homepage' => $https($e['homepage'] ?? null), 'repository' => $https($e['repository'] ?? null), 'versions' => $versions];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function decorate(array $entry, ?Plugin $installed): array
    {
        $clubarr = preg_replace('/-.*$/', '', (string) config('clubarr.version')) ?: '0.0.0';
        $latest = collect((array) $entry['versions'])->first(fn ($v) => Semver::satisfies($clubarr, $v['clubarr']));
        $entry['versions'] = array_map(fn ($v) => $v + ['compatible' => Semver::satisfies($clubarr, $v['clubarr']),
            'verified' => $entry['source'] === 'bundled' || ($v['sha256'] !== null && Trust::verify($v['sha256'], $v['signature']))], $entry['versions']);

        return $entry + [
            'latest' => $latest['version'] ?? null,
            'verified' => $entry['source'] === 'bundled' || ($latest !== null && Trust::verify((string) $latest['sha256'], $latest['signature'])),
            'installed' => $installed?->version,
            'installedState' => $installed?->state,
            'installedPreview' => $installed === null ? null : Theme::preview($installed->manifest),
            'installedUrl' => $installed === null ? null : route('filament.admin.studio.plugins.show', array_combine(['vendor', 'name'], explode('/', $installed->id, 2))),
            'update' => $installed !== null && $latest !== null && Semver::compare($latest['version'], $installed->version) > 0 ? $latest['version'] : null,
        ];
    }

    /** Downloads a registry version (https, limited, SHA-256 checked) and installs it. */
    public function install(string $source, string $id, string $version, bool $trusted, ?User $by): Plugin
    {
        if (PluginManager::retired($id)) {
            throw new InvalidPlugin([__('This plugin is no longer available for installation.')]);
        }
        if ($source === 'bundled') {
            return app(PluginManager::class)->installBundled($id, $by, $version);
        }
        if (! in_array($source, self::registries(), true)) {
            throw new InvalidPlugin([__('That registry is not one of your sources.')]);
        }
        $entry = collect($this->index($source)['plugins'])->firstWhere('id', $id);
        $release = $entry === null ? null : collect((array) $entry['versions'])->firstWhere('version', $version);
        if ($release === null) {
            throw new InvalidPlugin([__('That version is not in the registry.')]);
        }
        $clubarr = preg_replace('/-.*$/', '', (string) config('clubarr.version')) ?: '0.0.0';
        if (! Semver::satisfies($clubarr, $release['clubarr'])) {
            throw new InvalidPlugin([__('This version is not compatible with your Clubarr.')]);
        }
        if (! self::allowedUrl($release['url'])) {
            throw new InvalidPlugin([__('The download address is not a public https address.')]);
        }
        $zip = tempnam(sys_get_temp_dir(), 'plugin');
        try {
            $max = (int) config('plugins.max_package_bytes');
            // Stop as soon as it is too large, not after it is all in memory.
            $response = self::safeGet($release['url'], ['sink' => $zip, 'progress' => function ($total, $received) use ($max) {
                if ($total > $max || $received > $max) {
                    throw new \RuntimeException('Too large.');
                }
            }], 60);
            clearstatcache(true, $zip);
            if (filesize($zip) === 0 && strlen($response->body()) <= $max) {
                file_put_contents($zip, $response->body()); // a client that does not stream to the sink (Http::fake)
                clearstatcache(true, $zip);
            }
            if (! $response->successful() || filesize($zip) > $max) {
                throw new InvalidPlugin([__('The download failed or was too large.')]);
            }
            if (! hash_equals($release['sha256'], (string) hash_file('sha256', $zip))) {
                throw new InvalidPlugin([__('The download does not match the registry\'s checksum. Nothing was installed.')]);
            }

            return app(PluginManager::class)->install($zip, 'registry:'.$source, $release['signature'], $trusted, $by, $id, $version);
        } finally {
            @unlink($zip);
        }
    }

    /** @return list<array{id: string, installed: string, latest: string, source: string}> installed plugins with a newer compatible version */
    public function updates(): array
    {
        return array_values(array_map(fn ($e) => ['id' => $e['id'], 'installed' => $e['installed'], 'latest' => $e['update'], 'source' => $e['source']],
            array_filter($this->entries(), fn ($e) => $e['update'] !== null)));
    }
}
