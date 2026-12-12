<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Catalogue;
use App\Commerce\Checkout\AdminSetupProgress;
use App\Commerce\Checkout\AdminTestPurchase;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Support\Currencies;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminNavigation;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Commerce → Settings, "General & storefront" (architecture §9.2). Needs commerce.gateways. */
final class CommerceSettingsController
{
    public function show(Request $request, SiteSettings $settings, CommerceMode $mode, Catalogue $catalogue): Response
    {
        $section = $request->routeIs('filament.admin.studio.commerce.settings.gateways') ? 'gateways' : 'general';
        $links = AdminNavigation::links($request->user());
        $progress = app(AdminSetupProgress::class)->inspect($links, $mode, $settings);

        return Inertia::render('CommerceSettings', StudioLayout::for($request->user(), $section === 'gateways' ? 'commerce-gateways' : 'commerce-settings') + [
            'section' => $section,
            'setupStatus' => $progress['status'],
            'nextSetupKey' => $progress['next'],
            'setupLinks' => array_intersect_key($links, array_flip(['commerce-settings', 'commerce-gateways', 'commerce-tax', 'commerce-legal', 'commerce-documents', 'commerce-products', 'commerce-capacity', 'commerce-storefront', 'commerce-test-center'])),
            'mode' => $mode->mode(),
            'storefrontUrl' => AdminRole::can($request->user(), Permission::COMMERCE_VIEW) ? route('filament.admin.studio.commerce.storefront.show', [], false) : null,
            'obligations' => $mode->obligations(),
            'values' => [
                'commerce_enabled' => $mode->enabled(),
                'commerce_currency' => (string) $settings->get('commerce_currency'),
            ],
            'currencies' => Currencies::codes(),
            'currencyLocked' => $catalogue->currencyLocked(),
            'gateways' => GatewayAccount::query()->orderBy('gateway')->get()->map(fn (GatewayAccount $a) => [
                'id' => $a->public_id, 'gateway' => $a->gateway, 'environment' => $a->environment, 'label' => $a->label, 'enabled' => $a->enabled,
                'webhookUrl' => url("/api/commerce/webhooks/{$a->gateway}/{$a->public_id}"), 'merchantRef' => $a->merchant_ref,
                'lastTestAt' => $a->last_test_at?->toIso8601String(), 'lastTestOk' => $a->last_test_ok,
                'currencies' => $a->currencies()->orderBy('currency')->pluck('currency'),
            ]),
            'availableGateways' => app(GatewayRegistry::class)->available(),
            'testPurchaseAvailable' => (bool) config('clubarr.commerce_fake_gateway') && $mode->enabled() && GatewayAccount::query()
                ->where('gateway', 'fake')->where('environment', 'sandbox')->where('enabled', true)
                ->whereHas('currencies', fn ($q) => $q->where('currency', $settings->get('commerce_currency'))->where('one_time', true))->exists(),
            'reauthenticated' => RequireRecentAuthentication::fresh($request),
            'saveUrl' => route('filament.admin.studio.commerce.settings.save'),
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
        ]);
    }

    public function testPurchase(Request $request, SiteSettings $settings, CommerceMode $mode, AdminTestPurchase $test): RedirectResponse
    {
        abort_unless(config('clubarr.commerce_fake_gateway') && $mode->enabled(), 404);
        $data = $request->validate(['outcome' => ['required', Rule::in(['succeeded', 'failed', 'canceled'])]]);
        $account = GatewayAccount::query()->where('gateway', 'fake')->where('environment', 'sandbox')->where('enabled', true)->firstOrFail();
        $result = $test->simulate($account, (string) $settings->get('commerce_currency'), $data['outcome']);
        Audit::log('commerce.admin_test_purchase', null, ['status' => $result['status'], 'currency' => $result['currency']]);
        $label = match ($result['status']) {
            'succeeded' => __('Succeeded'),
            'failed' => __('Failed'),
            default => __('Canceled'),
        };

        return to_route('filament.admin.studio.commerce.settings')->with('status',
            __('Isolated test result: :status (:amount :currency). No order or payment was recorded.', [
                'status' => $label, 'amount' => $result['amount'], 'currency' => $result['currency'],
            ]));
    }

    public function save(Request $request, SiteSettings $settings, CommerceMode $mode, Catalogue $catalogue): RedirectResponse
    {
        $data = $request->validate([
            'commerce_enabled' => ['required', 'boolean'],
            'commerce_currency' => ['required_if_accepted:commerce_enabled', 'nullable', 'string', Rule::in(Currencies::codes())],
        ], ['commerce_currency.required_if_accepted' => __('Choose the shop currency.')]);

        $enable = (bool) $data['commerce_enabled'];
        if ($enable && $catalogue->currencyLocked() && $data['commerce_currency'] !== $settings->get('commerce_currency')) {
            return back()->withErrors(['commerce_currency' => __('The shop currency is locked because prices exist.')]);
        }
        if (! $enable && $mode->enabled() && $mode->obligations() !== []) {
            return back()->withErrors(['commerce_enabled' => __('Commerce still has open obligations. Close them first.')]);
        }
        if (! $enable && ! $mode->enabled()) {
            return to_route('filament.admin.studio.commerce.settings');
        }

        // The storefront is opened from Products (commerce.catalogue); turning Commerce off closes it.
        $changes = ['commerce_enabled' => $enable ? '1' : '0'] + ($enable ? [] : ['commerce_storefront_open' => '0']);
        if ($enable) {
            $changes['commerce_currency'] = (string) $data['commerce_currency'];
        }
        if ($mode->setupPluginActive()) {
            $changes['internal_commerce_plugin_setup'] = '1';
        }
        $before = $mode->mode();
        $settings->set($changes);
        Audit::log('commerce.settings.changed', null, ['from' => $before, 'to' => $mode->mode(), 'currency' => $changes['commerce_currency'] ?? null]);

        return to_route('filament.admin.studio.commerce.settings')->with('status', __('Commerce settings saved.'));
    }
}
