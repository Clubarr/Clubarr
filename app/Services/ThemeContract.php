<?php

namespace App\Services;

final class ThemeContract
{
    public const VERSION = 3;

    public static function version(mixed $value): int
    {
        return in_array($value, [2, self::VERSION], true) ? $value : 1;
    }

    /** @return array<string, string> */
    public static function preset(mixed $name): array
    {
        if (! is_string($name)) {
            return [];
        }

        // Only the shipped registry supplies CSS names and values.
        static $presets = null;
        $presets ??= json_decode(file_get_contents(resource_path('theme/presets.json')), true, flags: JSON_THROW_ON_ERROR);

        return $presets[$name] ?? [];
    }
}
