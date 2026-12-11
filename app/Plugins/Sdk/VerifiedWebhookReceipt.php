<?php

namespace App\Plugins\Sdk;

final readonly class VerifiedWebhookReceipt
{
    public function __construct(
        public int $id,
        public string $pluginId,
        public string $endpoint,
        public string $eventKey,
        public string $body,
    ) {}
}
