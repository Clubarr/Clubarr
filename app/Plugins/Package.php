<?php

namespace App\Plugins;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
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
            foreach ($entries as $name => $index) {
                $relative = substr($name, strlen($prefix));
                if ($relative === '' || str_ends_with($relative, '/')) {
                    continue;
                }
                if (! in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), $allowed, true)) {
                    File::deleteDirectory($staging);
                    throw new InvalidPlugin([__('":file" is not allowed in a :type package.', ['file' => $relative, 'type' => $manifest->type()])]);
                }
                File::ensureDirectoryExists(dirname($staging.'/'.$relative), 0750);
                file_put_contents($staging.'/'.$relative, (string) $archive->getFromIndex($index));
            }
            if ($manifest->type() === 'extension') {
                self::lint($staging);
            }
            if ($manifest->type() === 'language' && ! is_file($staging.'/'.$manifest->data['language']['file'])) {
                File::deleteDirectory($staging);
                throw new InvalidPlugin([__('The language file named in plugin.json is missing.')]);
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
            $result = Process::timeout(20)->run([PHP_BINARY, '-l', $file->getPathname()]);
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
