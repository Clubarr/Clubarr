<?php

namespace App\Commerce\Fulfilment;

use App\Commerce\Membership\FulfilAccessOrder;

/** Explicit allowlist: installing or configuring a dormant handler does not enable purchasing. */
final class FulfilmentRegistry
{
    public function handler(string $kind): ?FulfilmentHandler
    {
        return match ($kind) {
            'access' => app(FulfilAccessOrder::class),
            default => null,
        };
    }

    public function capable(string $kind): bool
    {
        return $this->handler($kind)?->capable() ?? false;
    }
}
