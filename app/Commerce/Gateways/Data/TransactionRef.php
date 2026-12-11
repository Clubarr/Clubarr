<?php

namespace App\Commerce\Gateways\Data;

use InvalidArgumentException;

/**
 * A typed provider transaction identifier from a verified fresh fetch (disputes contract rev. 2, Clubarr-dev #46).
 * Matching uses equal type and ref only, never member, amount or email; different types are never equated.
 */
final readonly class TransactionRef
{
    public const TYPES = ['stripe_payment_intent', 'stripe_charge', 'paypal_capture', 'paypal_sale'];

    public function __construct(public string $type, public string $ref)
    {
        if (! in_array($type, self::TYPES, true) || $ref === '' || strlen($ref) > 190) {
            throw new InvalidArgumentException('Invalid provider transaction reference.');
        }
    }

    /** @return array{type: string, ref: string} */
    public function toArray(): array
    {
        return ['type' => $this->type, 'ref' => $this->ref];
    }
}
