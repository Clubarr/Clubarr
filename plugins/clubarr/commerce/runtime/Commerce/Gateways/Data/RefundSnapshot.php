<?php

namespace App\Commerce\Gateways\Data;

use App\Commerce\Support\Money;

/** A refund as the provider reports it. */
final readonly class RefundSnapshot
{
    public function __construct(public string $providerRefundRef, public string $status, public Money $amount) {}
}
