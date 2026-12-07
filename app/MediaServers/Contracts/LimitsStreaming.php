<?php

namespace App\MediaServers\Contracts;

/**
 * A server whose user settings can forbid transcoding or remuxing (Direct
 * Stream) and cap the remote bitrate, so the server itself enforces it
 * (Jellyfin, Emby). Plex and Silo can't per user: those rules are watched
 * and acted on after the fact.
 */
interface LimitsStreaming
{
    /** @param  int|null  $bitrateKbps  null: no limit */
    public function limitStreaming(string $remoteId, bool $transcode, bool $directStream, ?int $bitrateKbps): void;
}
