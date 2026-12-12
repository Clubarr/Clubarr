<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductAvailability;
use App\Commerce\Checkout\StartCheckout;
use App\Commerce\Checkout\StoreAvailability;
use App\Commerce\CommerceMode;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Support\Currencies;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final class CommerceStorefrontController
{
    /** Read-only diagnostics; opening the shop remains a separate catalogue action. */
    public function show(Request $request, CommerceMode $mode, SiteSettings $settings, StoreAvailability $storefront, StartCheckout $checkout, ConsentVersions $consents, ProductAvailability $availability): Response
    {
        $state = $storefront->check();
        $enabled = $mode->enabled();
        $currency = (string) $settings->get('commerce_currency');
        $currencyReady = in_array($currency, Currencies::codes(), true);
        $account = $currencyReady ? $checkout->account($currency) : null;

        try {
            $consents->current();
            $legalReady = true;
        } catch (InvalidArgumentException) {
            $legalReady = false;
        }

        // Check the catalogue even while the storefront is closed. Checkout
        // capability is not the same thing as successful product delivery.
        $visible = 0;
        $checkoutReady = 0;
        $saleReady = 0;
        $conditionalDelivery = 0;
        $sandboxDelivery = $account?->gateway === 'fake' && $account->environment === 'sandbox'
            && config('clubarr.commerce_fake_gateway') && config('clubarr.commerce_sandbox_fulfilment');
        foreach (Product::query()->where('active', true)->whereNull('archived_at')->whereIn('visible', ['public', 'members'])->lazyById(100) as $product) {
            $visible++;
            if ($account === null) {
                continue;
            }
            $reasons = array_column($availability->reasons($product, $currency, $account), 'code');
            // Price readiness deliberately excludes only the separate delivery gate.
            // Actual sale readiness still requires every shared policy check to pass.
            if (array_diff($reasons, ['no_delivery']) === []) {
                $checkoutReady++;
            }
            if ($reasons !== []) {
                continue;
            }
            $saleReady++;
            if ($sandboxDelivery && $product->kind === 'access') {
                $conditionalDelivery++;
            }
        }

        $settingsUrl = AdminRole::can($request->user(), Permission::COMMERCE_GATEWAYS)
            ? route('filament.admin.studio.commerce.settings', [], false) : null;
        $productsUrl = $enabled ? route('filament.admin.studio.commerce.products', [], false) : null;
        $legalUrl = $enabled && $settingsUrl !== null ? route('filament.admin.studio.commerce.settings.legal', [], false) : null;

        return Inertia::render('CommerceStorefront', StudioLayout::for($request->user(), 'commerce-storefront') + [
            'state' => $state['state'],
            'requestedOpen' => $mode->purchasesAllowed(),
            'reasons' => $state['reasons'],
            'currency' => $currency,
            'paymentMode' => $account?->environment,
            'counts' => ['visible' => $visible, 'checkoutReady' => $checkoutReady, 'saleReady' => $saleReady, 'conditionalDelivery' => $conditionalDelivery],
            'checks' => [
                'commerce' => ['ready' => $enabled, 'url' => $settingsUrl],
                'currency' => ['ready' => $currencyReady, 'url' => $settingsUrl],
                'gateway' => ['ready' => $account !== null, 'url' => $settingsUrl !== null ? route('filament.admin.studio.commerce.settings.gateways', [], false) : null],
                'legal' => ['ready' => $legalReady, 'url' => $legalUrl],
                'products' => ['ready' => $checkoutReady > 0, 'url' => $productsUrl],
                // F2/F7/F8 must replace this development-only limitation with
                // the shared delivery-capability policy before real payments.
                'delivery' => ['ready' => false, 'url' => null],
            ],
            'testCenterUrl' => $enabled && $settingsUrl !== null && config('clubarr.commerce_fake_gateway')
                ? route('filament.admin.studio.commerce.settings.test-center', [], false) : null,
            'settingsUrl' => $settingsUrl,
            'productsUrl' => $productsUrl,
            'storeUrl' => $enabled ? route('filament.app.store.index', [], false) : null,
        ]);
    }
}
