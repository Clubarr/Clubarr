<?php

namespace App\MediaServers\Contracts;

use App\MediaServers\Data\SessionData;

/** The server can say what is playing now (Jellyfin and Emby /Sessions, Plex /status/sessions). */
interface ReadsSessions
{
    /** @return list<SessionData> */
    public function sessions(): array;

    /** A poster from a session's posterRef: [type, body], or null. */
    public function sessionPoster(string $ref): ?array;
}
