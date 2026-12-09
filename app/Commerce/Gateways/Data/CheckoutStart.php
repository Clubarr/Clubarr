<?php

namespace App\Commerce\Gateways\Data;

/** Where to send the buyer, and the provider's reference for the payment. */
final readonly class CheckoutStart
{
    public function __construct(public string $redirectUrl, public string $providerRef) {}
}
