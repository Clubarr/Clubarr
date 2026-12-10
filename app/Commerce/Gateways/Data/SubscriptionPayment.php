<?php

namespace App\Commerce\Gateways\Data;

use App\Commerce\Support\Money;
use Carbon\CarbonInterface;

/** The latest invoice or sale of a subscription as the provider reports it, with the period it pays for. */
final readonly class SubscriptionPayment
{
    public function __construct(
        public string $reference,
        public Money $amount,
        public CarbonInterface $periodStart,
        public CarbonInterface $periodEnd,
        public bool $paid,
        public bool $trial,
    ) {}
}
