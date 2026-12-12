<?php

namespace App\Commerce\Gateways\Data;

/** A webhook whose signature was verified. The payload is never acted on without a fresh fetch (§6.2). */
final readonly class VerifiedEvent
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(public string $providerEventId, public string $type, public array $payload) {}
}
