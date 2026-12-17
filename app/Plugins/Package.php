<?php

namespace App\Plugins;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\PhpExecutableFinder;
use ZipArchive;

/**
 * A plugin zip, checked before anything is written where it counts: size
 * and file limits, no absolute paths, no "..", no links, only data files in
 * language packs and themes. Extracted by hand (never extractTo) into a
 * staging folder; plugin.json may sit at the root or in one top folder.
 */
final class Package
{
    private const DATA_FILES = ['json', 'md', 'txt'];

    private const CODE_FILES = ['php', 'json', 'md', 'txt', 'sql'];

    /** @return array{dir: string, manifest: Manifest, checksum: string} the staging folder, to be moved or removed */
    public static function extract(string $zip): array
    {
        $max = (int) config('plugins.max_package_bytes');
        if (! is_file($zip) || filesize($zip) === 0 || filesize($zip) > $max) {
            throw new InvalidPlugin([__('The package is empty or larger than :mb MB.', ['mb' => intdiv($max, 1024 * 1024)])]);
        }
        $archive = new ZipArchive;
        if ($archive->open($zip) !== true) {
            throw new InvalidPlugin([__('The package is not a zip file.')]);
        }
        try {
            $entries = self::entries($archive, $max);
            $prefix = self::prefix(array_keys($entries));
            $manifestIndex = $entries[$prefix.'plugin.json'] ?? null;
            if ($manifestIndex === null) {
                throw new InvalidPlugin([__('plugin.json is missing.')]);
            }
            $data = json_decode((string) $archive->getFromIndex($manifestIndex), true);
            $manifest = Manifest::fromArray(is_array($data) ? $data : []);
            $allowed = $manifest->type() === 'extension' ? self::CODE_FILES : self::DATA_FILES;
            $staging = Plugins::path().'/.staging/'.Str::random(16);
            File::ensureDirectoryExists($staging, 0750);
            $written = 0;
            $languageFile = $manifest->type() === 'language' ? ltrim((string) $manifest->data['language']['file'], '/') : null;
            foreach ($entries as $name => $index) {
                $relative = substr($name, strlen($prefix));
                if ($relative === '' || str_ends_with($relative, '/')) {
                    continue;
                }
                $assetName = str_starts_with($relative, 'assets/') && in_array('assets', $manifest->permissions(), true) ? substr($relative, 7) : null;
                $assetDigest = $assetName !== null ? ($manifest->assets()[$assetName] ?? null) : null;
                if ($assetDigest === null && ! in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), $allowed, true)) {
                    File::deleteDirectory($staging);
                    throw new InvalidPlugin([__('":file" is not allowed in a :type package.', ['file' => $relative, 'type' => $manifest->type()])]);
                }
                // A language pack's only JSON besides plugin.json is its own language file: an en.json
                // next to it would otherwise change Clubarr's English texts for everyone.
                if ($languageFile !== null && strtolower(pathinfo($relative, PATHINFO_EXTENSION)) === 'json' && ! in_array($relative, ['plugin.json', $languageFile], true)) {
                    File::deleteDirectory($staging);
                    throw new InvalidPlugin([__('A language pack may contain only plugin.json and its own language file as JSON (":file" is not allowed).', ['file' => $relative])]);
                }
                $bytes = (string) $archive->getFromIndex($index);
                if ($assetName !== null && ($assetDigest === null || RasterAsset::mime($assetName, $bytes, $assetDigest) === null)) {
                    File::deleteDirectory($staging);
                    throw new InvalidPlugin([__('Invalid or undeclared plugin asset.')]);
                }
                $written += strlen($bytes); // the real size, not the size the zip claims
                if ($written > $max * 5) {
                    File::deleteDirectory($staging);
                    throw new InvalidPlugin([__('The package unpacks to too much data.')]);
                }
                File::ensureDirectoryExists(dirname($staging.'/'.$relative), 0750);
                file_put_contents($staging.'/'.$relative, $bytes);
            }
            foreach ($manifest->assets() as $assetName => $digest) {
                if (! is_file($staging.'/assets/'.$assetName)) {
                    File::deleteDirectory($staging);
                    throw new InvalidPlugin([__('A declared plugin asset is missing.')]);
                }
            }
            if ($manifest->type() === 'extension') {
                self::lint($staging);
            }
            if ($languageFile !== null) {
                $lines = is_file($staging.'/'.$languageFile) && filesize($staging.'/'.$languageFile) <= 2_000_000 ? json_decode((string) file_get_contents($staging.'/'.$languageFile), true) : null;
                // Laravel's loader stops every page in that language on a broken file, so only a flat map of texts gets in.
                if (! is_array($lines) || array_is_list($lines) && $lines !== [] || array_filter($lines, fn ($v, $k) => ! is_string($k) || ! is_string($v), ARRAY_FILTER_USE_BOTH) !== []) {
                    File::deleteDirectory($staging);
                    throw new InvalidPlugin([__('The language file must exist and be a JSON object of English text => translation (at most 2 MB).')]);
                }
            }

            return ['dir' => $staging, 'manifest' => $manifest, 'checksum' => hash_file('sha256', $zip)];
        } finally {
            $archive->close();
        }
    }

    /** Every PHP file must at least parse; a broken file never reaches the plugins folder. */
    private static function lint(string $dir): void
    {
        foreach (File::allFiles($dir) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            // PHP_BINARY is php-fpm under the web server; the CLI binary does the lint.
            $result = Process::timeout(20)->run([(new PhpExecutableFinder)->find(false) ?: 'php', '-l', $file->getPathname()]);
            if (! $result->successful()) {
                File::deleteDirectory($dir);
                throw new InvalidPlugin([__(':file has a PHP error: :error', ['file' => $file->getRelativePathname(), 'error' => mb_substr(trim(str_replace($dir, '', $result->output().$result->errorOutput())), 0, 200)])]);
            }
        }
    }

    /** @return array<string, int> safe entry name => index */
    private static function entries(ZipArchive $archive, int $max): array
    {
        if ($archive->numFiles > (int) config('plugins.max_files')) {
            throw new InvalidPlugin([__('The package has too many files.')]);
        }
        $entries = [];
        $total = 0;
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $stat = $archive->statIndex($i);
            $name = (string) ($stat['name'] ?? '');
            $archive->getExternalAttributesIndex($i, $os, $attributes);
            $isLink = $os === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000;
            $clean = rtrim($name, '/');
            if ($name === '' || $isLink || ($clean !== '' && ! Manifest::safePath($clean))) {
                throw new InvalidPlugin([__('The package contains an unsafe path or link: :name', ['name' => mb_substr($name, 0, 100)])]);
            }
            $total += (int) ($stat['size'] ?? 0);
            if ($total > $max * 5) {
                throw new InvalidPlugin([__('The package unpacks to too much data.')]);
            }
            $entries[$name] = $i;
        }

        return $entries;
    }

    /** @param list<string> $names */
    private static function prefix(array $names): string
    {
        if (in_array('plugin.json', $names, true)) {
            return '';
        }
        $tops = array_unique(array_map(fn (string $n) => explode('/', $n)[0], $names));

        return count($tops) === 1 && in_array($tops[0].'/plugin.json', $names, true) ? $tops[0].'/' : '';
    }
}
