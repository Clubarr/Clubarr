<?php

namespace App\Commerce\Gateways;

use InvalidArgumentException;

/** The gateways this installation may use. Stripe (F3) and PayPal (F4) join here. */
final class GatewayRegistry
{
    /** @return list<string> */
    public function available(): array
    {
        return config('clubarr.commerce_fake_gateway') ? ['fake'] : [];
    }

    public function get(string $key): Gateway
    {
        return match (in_array($key, $this->available(), true) ? $key : null) {
            'fake' => app(FakeGateway::class),
            default => throw new InvalidArgumentException("Gateway not available: {$key}"),
        };
    }
}
