<?php

namespace App\MediaServers\Contracts;

/** A server that can show a message on the screen of one playback (Jellyfin, Emby). */
interface MessagesSessions
{
    public function messageSession(string $controlId, string $header, string $text): void;
}
