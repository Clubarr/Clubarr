<?php

namespace App\Commerce\Gateways\Data;

use App\Commerce\Support\Money;

/** What a gateway needs to start a provider-managed subscription; priced on the server, referenced by the order ULID. */
final readonly class SubscriptionRequest
{
    public function __construct(
        public string $orderReference,
        public Money $amount,
        public string $interval,
        public int $intervalCount,
        public int $trialDays,
        public string $description,
        public string $returnUrl,
        public string $cancelUrl,
        public string $idempotencyKey,
        /** The Clubarr price, for gateways that keep a plan per price (PayPal). */
        public ?int $priceId = null,
    ) {}
}
