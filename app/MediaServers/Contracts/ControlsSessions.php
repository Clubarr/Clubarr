<?php

namespace App\MediaServers\Contracts;

/**
 * A server whose API can stop one playback (Phase 8 enforcement). The
 * control id is SessionData::$controlId. Throws MediaServerException when
 * the server refuses (Plex: stopping streams needs Plex Pass).
 */
interface ControlsSessions
{
    public function stopSession(string $controlId, string $reason): void;
}
