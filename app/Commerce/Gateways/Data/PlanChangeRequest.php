<?php

namespace App\Commerce\Gateways\Data;

use App\Commerce\Support\Money;
use Carbon\CarbonInterface;

/** Switch a provider subscription to new terms from the next renewal (no proration, no new trial). */
final readonly class PlanChangeRequest
{
    public function __construct(
        public Money $amount,
        public string $interval,
        public int $intervalCount,
        public string $description,
        public CarbonInterface $effectiveAt,
        public string $idempotencyKey,
    ) {}
}
