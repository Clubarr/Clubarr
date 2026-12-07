<?php

namespace App\Plugins;

/**
 * Just enough semantic versioning for plugins: compare versions and check
 * constraints like "^1.2", "~0.34", ">=0.34 <1.0", "1.2.3", "*", "a || b".
 * Pre-release tags (-beta) compare lower than the release.
 */
final class Semver
{
    public static function valid(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/D', $version) === 1;
    }

    public static function compare(string $a, string $b): int
    {
        [$ma, $pa] = self::split($a);
        [$mb, $pb] = self::split($b);

        return $ma <=> $mb ?: match (true) {
            $pa === $pb => 0, $pa === '' => 1, $pb === '' => -1, default => strcmp($pa, $pb) <=> 0,
        };
    }

    public static function satisfies(string $version, string $constraint): bool
    {
        foreach (explode('||', $constraint) as $alternative) {
            $parts = preg_split('/\s+/', trim($alternative)) ?: [];
            if ($parts !== [] && array_reduce($parts, fn (bool $ok, string $part) => $ok && self::one($version, $part), true)) {
                return true;
            }
        }

        return false;
    }

    /** A constraint the parser understands. */
    public static function validConstraint(string $constraint): bool
    {
        foreach (explode('||', $constraint) as $alternative) {
            foreach (preg_split('/\s+/', trim($alternative)) ?: [] as $part) {
                if ($part !== '*' && preg_match('/^(\^|~|>=|<=|>|<|=)?\d+(\.\d+){0,2}(-[0-9A-Za-z.-]+)?$/D', $part) !== 1) {
                    return false;
                }
            }
        }

        return trim($constraint) !== '';
    }

    private static function one(string $version, string $part): bool
    {
        if ($part === '*' || $part === '') {
            return true;
        }
        preg_match('/^(\^|~|>=|<=|>|<|=)?(.+)$/D', $part, $m);
        $op = $m[1] ?? '';
        $target = self::pad($m[2] ?? '0');
        $cmp = self::compare($version, $target);
        [[$major, $minor]] = self::split($target);

        return match ($op) {
            '>=' => $cmp >= 0, '<=' => $cmp <= 0, '>' => $cmp > 0, '<' => $cmp < 0,
            '^' => $cmp >= 0 && self::compare($version, $major > 0 ? ($major + 1).'.0.0-0' : '0.'.($minor + 1).'.0-0') < 0,
            '~' => $cmp >= 0 && self::compare($version, $major.'.'.($minor + 1).'.0-0') < 0,
            default => $cmp === 0,
        };
    }

    private static function pad(string $version): string
    {
        [$core, $pre] = array_pad(explode('-', $version, 2), 2, null);
        $nums = array_pad(explode('.', $core), 3, '0');

        return implode('.', array_slice($nums, 0, 3)).($pre !== null ? '-'.$pre : '');
    }

    /** @return array{0: list<int>, 1: string} */
    private static function split(string $version): array
    {
        [$core, $pre] = array_pad(explode('-', self::pad($version), 2), 2, '');

        return [array_map('intval', explode('.', $core)), (string) $pre];
    }
}
