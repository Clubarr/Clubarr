<?php

namespace App\Commerce\Checkout;

use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\ConsentVersions;
use App\Services\SiteSettings;
use InvalidArgumentException;

/**
 * The storefront's state, shared by the member navigation and the store pages:
 * off (Commerce not on: invisible), closed (storefront closed), unconfigured (no usable gateway or
 * legal pages), open. Only "open" shows the store in the navigation.
 */
final class StoreAvailability
{
    public function __construct(
        private readonly CommerceMode $mode,
        private readonly SiteSettings $settings,
        private readonly StartCheckout $checkout,
        private readonly ConsentVersions $consents,
    ) {}

    /** @return array{state: string, reasons: list<array{code: string, message: string}>, currency: string, account: ?GatewayAccount} */
    public function check(): array
    {
        $currency = (string) $this->settings->get('commerce_currency');
        if (! $this->mode->enabled()) {
            return ['state' => 'off', 'reasons' => [], 'currency' => $currency, 'account' => null];
        }
        if (! $this->mode->purchasesAllowed()) {
            return ['state' => 'closed', 'reasons' => [], 'currency' => $currency, 'account' => null];
        }
        $reasons = [];
        $account = $this->checkout->account($currency);
        if ($account === null) {
            $reasons[] = ['code' => 'no_gateway', 'message' => __('No enabled gateway accepts the shop currency. Add or enable one under Commerce settings → Gateways.')];
        }
        try {
            $this->consents->current();
        } catch (InvalidArgumentException) {
            $reasons[] = ['code' => 'legal_missing', 'message' => __('Choose published terms, refund and privacy pages under Commerce → Legal pages.')];
        }

        return ['state' => $reasons === [] ? 'open' : 'unconfigured', 'reasons' => $reasons, 'currency' => $currency, 'account' => $account];
    }

    public function open(): bool
    {
        return $this->check()['state'] === 'open';
    }
}
