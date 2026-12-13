<?php

namespace App\Services;

use App\Plugins\Manifest;
use App\Plugins\Semver;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;
use stdClass;
use Throwable;
use ZipArchive;

/** A saved design draft is data only. It never participates in theme resolution. */
final class ThemeStudio
{
    public const MAX_BYTES = 32768;

    public static function savedDraft(): ?string
    {
        $stored = app(SiteSettings::class)->get('theme_studio_draft');

        return $stored === null ? null : self::normalize($stored);
    }

    /** A draft is stored but no longer passes validation (for example after a stricter token contract). */
    public static function savedDraftInvalid(): bool
    {
        $stored = app(SiteSettings::class)->get('theme_studio_draft');

        return $stored !== null && $stored !== '' && self::normalize($stored) === null;
    }

    public static function saveDraft(string $source): void
    {
        $normalized = self::normalize($source);
        if ($normalized === null) {
            throw ValidationException::withMessages(['draft' => __('Invalid or unsupported V3 draft. No changes were made.')]);
        }

        app(SiteSettings::class)->set(['theme_studio_draft' => $normalized]);
        Audit::log('theme.studio_draft_saved');
    }

    /** Copy a validated installed or bundled V3 manifest, without its identity. */
    public static function draftFromManifest(mixed $manifest): ?string
    {
        $preview = Theme::preview($manifest);
        if ($preview === null || $preview['engine'] !== ThemeContract::VERSION) {
            return null;
        }
        $preview['tokens'] = [
            'light' => (object) $preview['tokens']['light'],
            'dark' => (object) $preview['tokens']['dark'],
        ];
        $preview['effects'] = (object) $preview['effects'];

        return self::normalize(json_encode($preview, JSON_THROW_ON_ERROR));
    }

    /** Create an unsigned data-only package; never install or modify a draft. */
    public static function exportPackage(string $slug, string $name, string $version): string
    {
        $draft = self::savedDraft();
        if ($draft === null) {
            throw ValidationException::withMessages(['export' => __('Save a valid theme draft before exporting a package.')]);
        }
        if (! preg_match('/^[a-z0-9][a-z0-9-]{1,40}$/D', $slug)) {
            throw ValidationException::withMessages(['slug' => __('Use a lowercase theme slug with digits or dashes.')]);
        }
        if (! Semver::valid($version)) {
            throw ValidationException::withMessages(['version' => __('The version must be like 1.2.3.')]);
        }

        $current = preg_replace('/-.*$/', '', (string) config('clubarr.version'));
        if ($current === null || ! Semver::valid($current)) {
            throw new RuntimeException('Invalid Clubarr version for theme export.');
        }
        $data = [
            'id' => 'studio/'.$slug,
            'name' => $name,
            'version' => $version,
            'type' => 'theme',
            'clubarr' => '>='.$current,
            'sdk' => '1',
            'theme' => json_decode($draft, false, 16, JSON_THROW_ON_ERROR),
        ];
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        Manifest::fromArray(json_decode($json, true, 16, JSON_THROW_ON_ERROR));

        $path = tempnam(sys_get_temp_dir(), 'clubarr-theme-');
        if ($path === false) {
            throw new RuntimeException('Could not create theme export.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open theme export.');
            }
            $added = $zip->addFromString('plugin.json', $json);
            $closed = $zip->close();
            if (! $added || ! $closed) {
                throw new RuntimeException('Could not write theme export.');
            }

            return $path;
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    private static function normalize(string $source): ?string
    {
        if (strlen($source) > self::MAX_BYTES) {
            return null;
        }
        try {
            $draft = json_decode($source, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if ((! self::exactKeys($draft, ['engine', 'base', 'tokens']) && ! self::exactKeys($draft, ['engine', 'base', 'tokens', 'effects'])) || $draft->engine !== ThemeContract::VERSION
            || ! in_array($draft->base, Theme::THEMES, true) || ! self::exactKeys($draft->tokens, ['light', 'dark'])) {
            return null;
        }

        $tokens = new stdClass;
        foreach (['light', 'dark'] as $mode) {
            $input = $draft->tokens->{$mode};
            if (! $input instanceof stdClass) {
                return null;
            }
            $tokens->{$mode} = new stdClass;
            foreach (get_object_vars($input) as $name => $value) {
                $valid = Manifest::validToken((string) $name, $value, ThemeContract::VERSION);
                if (! $valid) {
                    return null;
                }
                $tokens->{$mode}->{$name} = $value;
            }
        }

        $normalized = ['engine' => ThemeContract::VERSION, 'base' => $draft->base, 'tokens' => $tokens];
        if (property_exists($draft, 'effects')) {
            if (! $draft->effects instanceof stdClass) {
                return null;
            }
            $effects = get_object_vars($draft->effects);
            foreach ($effects as $name => $value) {
                if (! is_string($value) || ! in_array($value, Manifest::THEME_EFFECTS[$name] ?? [], true)) {
                    return null;
                }
            }
            if ($effects !== []) {
                $normalized['effects'] = (object) $effects;
            }
        }

        return json_encode($normalized, JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $keys */
    private static function exactKeys(mixed $value, array $keys): bool
    {
        return $value instanceof stdClass && count(get_object_vars($value)) === count($keys)
            && array_diff($keys, array_keys(get_object_vars($value))) === [];
    }
}
