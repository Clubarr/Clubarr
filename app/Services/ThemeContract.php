<?php

namespace App\Services;

final class ThemeContract
{
    public const VERSION = 3;

    public const ACTION_GEOMETRY = [
        'button-radius', 'button-height', 'button-padding', 'button-font-size', 'button-weight', 'button-icon-size',
    ];

    /** @return list<string> */
    public static function adminActions(string $style, string $accent, string $foreground): array
    {
        return match ($style) {
            'filled' => ['--cx-action-bg:'.$accent, '--cx-action-text:'.$foreground, '--cx-action-border:transparent'],
            'outlined' => ['--cx-action-bg:transparent', '--cx-action-text:var(--cx-accent-text, var(--cx-accent-ink))', '--cx-action-border:currentColor'],
            default => [],
        };
    }

    public static function version(mixed $value): int
    {
        return in_array($value, [2, self::VERSION], true) ? $value : 1;
    }

    /** @return array<string, array{key: string, values: list<string>}> */
    public static function componentTokens(): array
    {
        static $tokens = null;
        if ($tokens === null) {
            $path = resource_path('theme/component-tokens.json');
            $decoded = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;
            $tokens = is_array($decoded) ? $decoded : [];
        }

        return $tokens;
    }

    public static function validComponentToken(string $name, mixed $value, int $engine): bool
    {
        $definition = self::componentTokens()[$name] ?? null;

        return $engine === self::VERSION && is_string($value) && $definition !== null
            && in_array($value, $definition['values'], true);
    }

    /**
     * @param  array<string, mixed>  $tokens
     * @return array<string, string>
     */
    public static function components(array $tokens, int $engine): array
    {
        if ($engine !== self::VERSION) {
            return [];
        }

        $resolved = self::preset($tokens['component-preset'] ?? null);
        foreach (self::componentTokens() as $name => $definition) {
            $value = $tokens[$name] ?? null;
            if (is_string($value) && self::validComponentToken($name, $value, $engine)) {
                $resolved[$definition['key']] = $value;
            }
        }

        foreach (['success', 'warning', 'error'] as $role) {
            $family = $resolved[$role.'-glyph'] ?? null;
            if ($family === 'plain' || $family === 'circle') {
                $resolved[$role.'-glyph-circle'] = $family === 'circle' ? 'inline-block' : 'none';
                $resolved[$role.'-glyph-plain'] = $family === 'plain' ? 'inline-block' : 'none';
            }
        }

        return $resolved;
    }

    /** @return array<string, string> */
    public static function preset(mixed $name): array
    {
        if (! is_string($name)) {
            return [];
        }

        // Only the shipped registry supplies CSS names and values.
        static $presets = null;
        if ($presets === null) {
            $path = resource_path('theme/presets.json');
            $decoded = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;
            $presets = is_array($decoded) ? $decoded : [];
        }

        return is_array($presets[$name] ?? null) ? $presets[$name] : [];
    }
}
