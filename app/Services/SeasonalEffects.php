<?php

namespace App\Services;

use DateTimeInterface;

final class SeasonalEffects
{
    public const PRESETS = ['christmas', 'new-year', 'halloween', 'spring', 'easter', 'summer', 'autumn', 'valentine'];

    /** @param array<string, mixed> $config */
    public static function preset(array $config, DateTimeInterface $date): ?string
    {
        $mode = $config['mode'] ?? 'auto';
        if ($mode === 'off') {
            return null;
        }
        if ($mode === 'manual') {
            $preset = $config['preset'] ?? null;

            return is_string($preset) && in_array($preset, self::PRESETS, true) ? $preset : null;
        }
        if ($mode !== 'auto') {
            return null;
        }

        $day = (int) $date->format('md');

        return match (true) {
            $day >= 1227 || $day <= 103 => 'new-year',
            $day >= 1201 => 'christmas',
            $day >= 1024 && $day <= 1031 => 'halloween',
            $day >= 207 && $day <= 214 => 'valentine',
            $day >= 901 && $day <= 1130 => 'autumn',
            $day >= 601 && $day <= 831 => 'summer',
            $day >= 301 && $day <= 531 => 'spring',
            default => 'christmas',
        };
    }
}
