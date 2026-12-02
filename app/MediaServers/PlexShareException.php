<?php

namespace App\MediaServers;

use Throwable;

/** A Plex invitation failure whose reason is safe to show in the join form and the audit log. */
class PlexShareException extends MediaServerException
{
    public function __construct(public readonly string $reason, string $message, ?int $status = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $status, previous: $previous);
    }
}
