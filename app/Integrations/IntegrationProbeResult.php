<?php

namespace App\Integrations;

/** Successful connection test metadata only; never includes connection credentials. */
final readonly class IntegrationProbeResult
{
    public function __construct(
        public IntegrationProvider $provider,
        public string $name,
        public ?string $version = null,
        public ?int $libraryCount = null,
    ) {}
}
