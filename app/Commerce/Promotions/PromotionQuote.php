<?php

namespace App\Commerce\Promotions;

use App\Commerce\Support\Money;

/** The server-computed discount for one code, price and quantity, with the immutable snapshot to store. */
final readonly class PromotionQuote
{
    /** @param array<string, mixed> $snapshot */
    public function __construct(public int $promotionId, public int $codeId, public Money $discount, public array $snapshot) {}
}
