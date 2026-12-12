<?php

namespace App\Commerce\Gateways\Data;

/** What a gateway can do. */
final readonly class Capabilities
{
    public function __construct(public bool $oneTime, public bool $subscriptions, public bool $partialRefund, public bool $customerPortal, public bool $taxCalculation) {}
}
