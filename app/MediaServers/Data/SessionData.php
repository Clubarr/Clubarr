<?php

namespace App\MediaServers\Data;

use App\Plugins\Marketplace;

/**
 * One playback going on now, as any server reports it. Null means the
 * server did not say (never a guessed value).
 */
final class SessionData
{
    public const DIRECT_PLAY = 'direct_play';

    public const DIRECT_STREAM = 'direct_stream';

    public const TRANSCODE = 'transcode';

    public function __construct(
        public string $key,
        public ?string $userId,
        public ?string $username,
        public string $title,
        public ?string $show = null,
        public ?string $episode = null,
        public ?string $type = null,
        public ?string $posterRef = null,
        public ?int $positionMs = null,
        public ?int $durationMs = null,
        public ?string $state = null,
        public ?string $client = null,
        public ?string $device = null,
        public ?string $platform = null,
        public ?string $videoCodec = null,
        public ?string $audioCodec = null,
        public ?int $height = null,
        public ?int $bitrateKbps = null,
        public ?int $bandwidthKbps = null,
        public ?string $decision = null,
        public ?string $transcodeReason = null,
        public ?bool $hardware = null,
        public ?string $library = null,
        // Phase 8: where and on what it plays, and a handle to stop or message this one playback.
        public ?string $ip = null,
        public ?string $deviceId = null,
        public ?bool $local = null,
        public ?string $controlId = null,
    ) {}

    /** A plain IP from what a server reports ("1.2.3.4", "1.2.3.4:5678", "[::1]:80", "::ffff:1.2.3.4"), or null. */
    public static function cleanIp(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $ip = trim($value);
        if (preg_match('/^\[([0-9a-fA-F:.]+)\](:\d+)?$/D', $ip, $m)) {
            $ip = $m[1];
        } elseif (substr_count($ip, ':') === 1) {
            $ip = explode(':', $ip)[0]; // IPv4 with a port
        }
        if (str_starts_with(strtolower($ip), '::ffff:') && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = substr($ip, 7);
        }

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    /** Private, loopback, link-local or CGNAT: on the server's own network (or a carrier's), not a place. */
    public static function isLocalIp(?string $ip): ?bool
    {
        if ($ip === null) {
            return null;
        }

        return ! Marketplace::publicAddress($ip);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $row */
    public static function fromArray(array $row): self
    {
        return new self(...array_intersect_key($row, get_class_vars(self::class)));
    }
}
