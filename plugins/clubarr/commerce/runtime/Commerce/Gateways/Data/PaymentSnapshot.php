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
        /** The provider's processing fee when it reports one (in its own, possibly settlement, currency); never inferred. */
        public ?Money $fee = null,
        /** @var list<TransactionRef> typed provider ids behind this payment, from the same verified fetch (disputes #46) */
        public array $transactionRefs = [],
    ) {}
}
