<?php

namespace App\Commerce\Gateways;

use InvalidArgumentException;

/** The gateways this installation may use. Stripe (F3) and PayPal (F4) join here. */
final class GatewayRegistry
{
    /** @return list<string> */
    public function available(): array
    {
        // Stripe runs in test mode only (live keys are refused); the fake gateway only on development installations.
        return config('clubarr.commerce_fake_gateway') ? ['fake', 'stripe', 'paypal'] : ['stripe', 'paypal'];
    }

    public function get(string $key): Gateway
    {
        return match (in_array($key, $this->available(), true) ? $key : null) {
            'fake' => app(FakeGateway::class),
            'stripe' => app(StripeGateway::class),
            'paypal' => app(PayPalGateway::class),
            default => throw new InvalidArgumentException("Gateway not available: {$key}"),
        };
    }
}
