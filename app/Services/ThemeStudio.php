<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

/** A saved design draft is data only. It never participates in theme resolution. */
final class ThemeStudio
{
    public const MAX_BYTES = 32768;

    public static function savedDraft(): ?string
    {
        $stored = app(SiteSettings::class)->get('theme_studio_draft');

        return $stored === null ? null : self::normalize($stored);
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
        if (! self::exactKeys($draft, ['engine', 'base', 'tokens']) || $draft->engine !== ThemeContract::VERSION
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
                $valid = match ($name) {
                    'component-preset' => ThemeContract::preset($value) !== [],
                    'button-style' => in_array($value, Theme::BUTTON_STYLES, true),
                    default => ThemeContract::validComponentToken((string) $name, $value, ThemeContract::VERSION),
                };
                if (! $valid) {
                    return null;
                }
                $tokens->{$mode}->{$name} = $value;
            }
        }

        return json_encode(['engine' => ThemeContract::VERSION, 'base' => $draft->base, 'tokens' => $tokens], JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $keys */
    private static function exactKeys(mixed $value, array $keys): bool
    {
        return $value instanceof stdClass && count(get_object_vars($value)) === count($keys)
            && array_diff($keys, array_keys(get_object_vars($value))) === [];
    }
}
