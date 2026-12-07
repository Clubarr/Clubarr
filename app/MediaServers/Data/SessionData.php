<?php

namespace App\MediaServers\Data;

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
    ) {}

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
