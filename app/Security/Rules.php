<?php

namespace App\Security;

use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Plugins\Sdk\Extensions;

/**
 * The rules an access policy can set: their labels, how a value is
 * checked, and per server type whether Clubarr can enforce it (stop the
 * stream, or have the server refuse it) or only watch it.
 */
final class Rules
{
    /** key => [label, type] */
    public const CATALOGUE = [
        'max_streams' => ['Most streams at the same time', 'count'],
        'max_transcodes' => ['Most transcodes at the same time', 'count'],
        'max_devices' => ['Most devices in 30 days', 'count'],
        'servers' => ['Allowed media servers', 'servers'],
        'libraries' => ['Allowed libraries', 'names'],
        'ip_allow' => ['Only from these networks (CIDR)', 'cidrs'],
        'ip_deny' => ['Never from these networks (CIDR)', 'cidrs'],
        'countries_allow' => ['Only from these countries', 'countries'],
        'countries_deny' => ['Never from these countries', 'countries'],
        'hours' => ['Only at these times', 'hours'],
        'direct_stream' => ['Direct Stream allowed', 'bool'],
        'transcode' => ['Transcoding allowed', 'bool'],
        'max_height' => ['Highest resolution (lines, e.g. 1080)', 'count'],
        'max_bitrate_kbps' => ['Highest bitrate (kbps)', 'count'],
    ];

    /** @return array<string, string> key => label, with rules plugins add */
    public static function labels(): array
    {
        $labels = array_map(fn (array $r) => $r[0], self::CATALOGUE);
        foreach (app(Extensions::class)->accessRules() as $key => $rule) {
            $labels[$key] = $rule['label'];
        }

        return $labels;
    }

    /**
     * How a server type can act on a rule that is broken.
     *
     * @return 'server'|'stop'|'monitor' server: the server itself refuses it; stop: Clubarr stops the stream; monitor: only seen and reported
     */
    public static function enforcement(string $rule, ServerType $type): string
    {
        $limits = in_array($type, [ServerType::Jellyfin, ServerType::Emby], true);
        $stops = in_array($type, [ServerType::Jellyfin, ServerType::Emby, ServerType::Plex], true);
        if ($limits && in_array($rule, ['transcode', 'direct_stream', 'max_bitrate_kbps'], true)) {
            return 'server';
        }

        return $stops ? 'stop' : 'monitor';
    }

    /** @return array<string, array<string, string>> rule => server type => how it is enforced */
    public static function matrix(): array
    {
        $types = MediaServer::query()->distinct()->pluck('type')->map(fn ($t) => $t instanceof ServerType ? $t : ServerType::from((string) $t))->all() ?: ServerType::cases();
        $out = [];
        foreach (array_keys(self::labels()) as $rule) {
            foreach ($types as $type) {
                $out[$rule][$type->value] = str_starts_with($rule, 'plugin:') ? (in_array($type, [ServerType::Silo], true) ? 'monitor' : 'stop') : self::enforcement($rule, $type);
            }
        }

        return $out;
    }

    /**
     * Cleans submitted rules: unknown keys dropped, values checked. Null or "" leaves a rule unset.
     *
     * @param  array<string, mixed>  $rules
     * @return array{0: array<string, mixed>, 1: list<string>} the clean rules and the errors
     */
    public static function clean(array $rules): array
    {
        $clean = [];
        $errors = [];
        $labels = self::labels();
        foreach ($rules as $key => $value) {
            if (! isset($labels[$key]) || $value === null || $value === '' || $value === []) {
                continue;
            }
            $type = self::CATALOGUE[$key][1] ?? 'plugin';
            $ok = match ($type) {
                'count' => is_numeric($value) && (int) $value >= 0 && (int) $value <= 1_000_000 ? (int) $value : null,
                'bool' => is_bool($value) || in_array($value, [0, 1, '0', '1'], true) ? (bool) $value : null,
                'servers' => is_array($value) ? array_values(array_map('intval', array_filter($value, 'is_numeric'))) : null,
                'names' => is_array($value) ? array_values(array_slice(array_map(fn ($v) => mb_substr((string) $v, 0, 120), array_filter($value, 'is_string')), 0, 200)) : null,
                'cidrs' => is_array($value) && array_filter($value, fn ($c) => ! is_string($c) || ! Network::validCidr($c)) === [] ? array_values(array_slice($value, 0, 100)) : null,
                'countries' => is_array($value) && array_filter($value, fn ($c) => ! is_string($c) || ! preg_match('/^[A-Z]{2}$/D', $c)) === [] ? array_values(array_slice($value, 0, 250)) : null,
                'hours' => self::hours($value),
                default => is_scalar($value) || is_array($value) ? $value : null,
            };
            if ($ok === null) {
                $errors[] = __(':rule has a value that is not valid.', ['rule' => __($labels[$key])]);

                continue;
            }
            $clean[$key] = $ok;
        }

        return [$clean, $errors];
    }

    /** @return array{days: list<int>, from: string, to: string, tz: string}|null */
    private static function hours(mixed $value): ?array
    {
        if (! is_array($value) || ! is_array($value['days'] ?? null) || ! is_string($value['from'] ?? null) || ! is_string($value['to'] ?? null)) {
            return null;
        }
        $days = array_values(array_unique(array_filter(array_map('intval', $value['days']), fn ($d) => $d >= 0 && $d <= 6)));
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/D';

        $tz = is_string($value['tz'] ?? null) && in_array($value['tz'], timezone_identifiers_list(), true) ? $value['tz'] : (string) config('clubarr.timezone', 'UTC');

        return $days !== [] && preg_match($time, $value['from']) && preg_match($time, $value['to']) ? ['days' => $days, 'from' => $value['from'], 'to' => $value['to'], 'tz' => $tz] : null;
    }
}
