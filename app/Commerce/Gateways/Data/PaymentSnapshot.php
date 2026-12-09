<?php

namespace App\Commerce\Gateways\Data;

use App\Commerce\Support\Money;

/**
 * The authoritative state of a payment from a fresh provider fetch, normalised (§3.1).
 * status: pending|succeeded|failed|canceled|refunded|partially_refunded.
 */
final readonly class PaymentSnapshot
{
    public function __construct(
        public string $providerRef,
        public string $status,
        public Money $amount,
        public ?string $orderReference,
        public ?string $merchantRef,
        public string $environment,
    ) {}
}
