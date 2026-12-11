<?php

namespace App\Commerce\Checkout;

use App\Commerce\Catalogue\Product;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Support\Currencies;
use App\Services\SiteSettings;
use InvalidArgumentException;

/** Local configuration evidence only; never a payment, delivery or legal acceptance gate. */
final class AdminSetupProgress
{
    /**
     * @param  array<string, string>  $links  Authorized navigation links only.
     * @return array{status: array<string, string>, next: ?string}
     */
    public function inspect(array $links, CommerceMode $mode, SiteSettings $settings): array
    {
        $currency = (string) $settings->get('commerce_currency');
        $validCurrency = in_array($currency, Currencies::codes(), true);
        $status = [];
        foreach (['commerce-settings', 'commerce-gateways', 'commerce-legal', 'commerce-tax', 'commerce-documents',
            'commerce-products', 'commerce-capacity', 'commerce-test-center', 'commerce-storefront'] as $key) {
            if (! isset($links[$key])) {
                continue;
            }
            $status[$key] = match ($key) {
                'commerce-settings' => $mode->enabled() && $validCurrency ? 'configured' : 'missing',
                'commerce-gateways' => $validCurrency && GatewayAccount::query()->where('enabled', true)
                    ->where('environment', 'sandbox')->whereIn('gateway', app(GatewayRegistry::class)->available())
                    ->where('last_test_ok', true)->whereNotNull('last_test_at')
                    ->whereHas('currencies', fn ($query) => $query->where('currency', $currency)->where('one_time', true))->exists()
                    ? 'configured' : 'missing',
                'commerce-legal' => $this->legalConfigured() ? 'configured' : 'missing',
                'commerce-documents' => SellerProfile::current() !== null ? 'configured' : 'missing',
                'commerce-products' => $validCurrency && Product::query()->where('active', true)->whereNull('archived_at')
                    ->whereIn('visible', ['public', 'members'])->whereHas('prices', fn ($query) => $query
                        ->where('active', true)->where('currency', $currency)->where('amount_minor', '>', 0))->exists()
                    ? 'configured' : 'missing',
                default => 'review',
            };
        }
        $next = array_search('missing', $status, true);
        if ($next === false) {
            $next = array_search('review', $status, true);
        }

        return ['status' => $status, 'next' => $next === false ? null : $next];
    }

    private function legalConfigured(): bool
    {
        try {
            app(ConsentVersions::class)->current();

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
