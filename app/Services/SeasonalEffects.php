<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;

final class SeasonalEffects
{
    public const PRESETS = ['christmas', 'new-year', 'halloween', 'spring', 'easter', 'summer', 'autumn', 'valentine'];

    private const PRIORITY = ['new-year', 'halloween', 'easter', 'valentine', 'christmas', 'autumn', 'summer', 'spring'];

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

        $day = $date->format('m-d');
        $schedule = $config['schedule'] ?? null;
        if (is_string($schedule) && trim($schedule) !== '') {
            $custom = json_decode($schedule, true);
            if (! is_array($custom)) {
                return null;
            }
            foreach (self::PRIORITY as $preset) {
                $range = $custom[$preset] ?? null;
                if (is_array($range) && count($range) === 2 && self::validDay($range[0] ?? null) && self::validDay($range[1] ?? null)) {
                    $start = $range[0];
                    $end = $range[1];
                    if ($start <= $end ? ($day >= $start && $day <= $end) : ($day >= $start || $day <= $end)) {
                        return $preset;
                    }
                }
            }

            return null;
        }

        $year = (int) $date->format('Y');
        $easter = self::easter($year);
        $easterStart = $easter->modify('-7 days')->format('m-d');
        $easterEnd = $easter->modify('+1 day')->format('m-d');

        return match (true) {
            $day >= '12-27' || $day <= '01-03' => 'new-year',
            $day >= '12-01' => 'christmas',
            $day >= '10-24' && $day <= '10-31' => 'halloween',
            $day >= '02-07' && $day <= '02-14' => 'valentine',
            $day >= $easterStart && $day <= $easterEnd => 'easter',
            $day >= '09-01' && $day <= '11-30' => 'autumn',
            $day >= '06-01' && $day <= '08-31' => 'summer',
            $day >= '03-01' && $day <= '05-31' => 'spring',
            default => null,
        };
    }

    /** Gregorian computus; no optional PHP calendar extension required. */
    private static function easter(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, intdiv($n, 31), $n % 31 + 1));
    }

    private static function validDay(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^\d{2}-\d{2}$/D', $value)) {
            return false;
        }

        return checkdate((int) substr($value, 0, 2), (int) substr($value, 3), 2000);
    }
}
