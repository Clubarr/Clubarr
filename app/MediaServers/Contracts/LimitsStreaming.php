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
    /**
     * Sets only the keys given; the server's other settings stay as they are.
     *
     * @param  array{transcode?: bool, direct_stream?: bool, max_bitrate_kbps?: int|null}  $limits  max_bitrate_kbps null or 0: no limit
     */
    public function limitStreaming(string $remoteId, array $limits): void;
}
