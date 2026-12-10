<?php

namespace App\Commerce\Gateways\Data;

use Carbon\CarbonInterface;

/** A subscription's authoritative state from a fresh provider fetch, normalised to revision 4 §5.2 statuses. */
final readonly class SubscriptionSnapshot
{
    public function __construct(
        public string $providerRef,
        public string $status,
        public ?CarbonInterface $periodStart,
        public ?CarbonInterface $periodEnd,
        public bool $cancelAtPeriodEnd,
        public ?CarbonInterface $trialEnd,
        public ?string $orderReference,
        public string $environment,
        public ?SubscriptionPayment $lastPayment,
    ) {}
}
