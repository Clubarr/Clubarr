<?php

namespace App\Commerce\Gateways\Data;

use App\Commerce\Support\Money;

/**
 * What a gateway needs to start a one-time checkout. Built from an order (F1d-2); the reference is
 * the order's public ULID, never an email (§3.1). The amount is computed on the server.
 */
final readonly class CheckoutRequest
{
    public function __construct(
        public string $orderReference,
        public Money $total,
        public string $description,
        public string $returnUrl,
        public string $cancelUrl,
        public string $idempotencyKey,
    ) {}
}
