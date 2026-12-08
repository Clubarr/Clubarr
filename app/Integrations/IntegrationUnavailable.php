<?php

namespace App\Integrations;

use App\MediaServers\MediaServerException;

/** A local cooldown, not a response from the remote server. */
final class IntegrationUnavailable extends MediaServerException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(__('This integration is temporarily unavailable. Try again in :seconds seconds.', ['seconds' => $retryAfter]));
    }
}
