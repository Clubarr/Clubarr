<?php

namespace App\Commerce\Gateways;

use App\Commerce\Support\Money;

/** C9: a price may be offered on an account only if it supports the currency, the minimum and the payment type. */
final class GatewayCurrencies
{
    public static function supports(GatewayAccount $account, Money $amount, bool $oneTime): bool
    {
        return $account->currencies()->where('currency', $amount->currency)->where('min_amount_minor', '<=', $amount->minor)
            ->where($oneTime ? 'one_time' : 'subscriptions', true)->exists();
    }
}
