<?php

namespace App\Commerce\Gateways\Data;

/** The outcome of a connection test (no money moves). */
final readonly class ConnectionResult
{
    public function __construct(public bool $ok, public ?string $merchantRef, public string $environment, public string $message) {}
}
