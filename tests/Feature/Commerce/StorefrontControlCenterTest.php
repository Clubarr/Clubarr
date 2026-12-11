<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\ConsentVersions;
use App\Models\SitePage;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontControlCenterTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/commerce/storefront';

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true, 'clubarr.commerce_sandbox_fulfilment' => false]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function configureCheckout(): GatewayAccount
    {
        foreach (ConsentVersions::DOCUMENTS as $document) {
            $page = SitePage::query()->create(['title' => $document, 'slug' => $document, 'body' => 'Test text.', 'published' => true]);
            app(SiteSettings::class)->set(['commerce_legal_'.$document.'_page' => (string) $page->id]);
        }
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => ['private' => 'never-expose-me'], 'webhook_secret' => 'never-expose-secret']);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);

        return $account;
    }

    private function product(string $kind, string $visible = 'members'): void
    {
        $product = Product::query()->forceCreate(['name' => $kind, 'kind' => $kind, 'active' => true, 'visible' => $visible, 'credits' => $kind === 'credits' ? 5 : null]);
        $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1000, 'tax_mode' => 'inclusive', 'access_days' => $kind === 'access' ? 30 : null]);
    }

    public function test_closed_shop_has_setup_diagnostics_without_opening_it(): void
    {
        $this->get(self::URL)->assertOk()->assertInertia(fn ($page) => $page->component('CommerceStorefront')
            ->where('state', 'closed')->where('requestedOpen', false)->where('testCenterUrl', '/admin/commerce/settings/test-center')
            ->where('checks.gateway.ready', false)->where('checks.legal.ready', false)
            ->where('counts.checkoutReady', 0)->where('counts.conditionalDelivery', 0));
        $this->assertSame('0', app(SiteSettings::class)->get('commerce_storefront_open'));
    }

    public function test_ready_checkout_is_not_misrepresented_as_ready_delivery(): void
    {
        $this->configureCheckout();
        $this->product('access');
        $this->product('credits');
        $this->product('access', 'hidden');
        app(SiteSettings::class)->set(['commerce_storefront_open' => '1']);

        $this->get(self::URL)->assertOk()->assertDontSee('never-expose-secret')->assertDontSee('never-expose-me')
            ->assertInertia(fn ($page) => $page->where('state', 'open')->where('requestedOpen', true)
                ->where('paymentMode', 'sandbox')->where('checks.gateway.ready', true)->where('checks.legal.ready', true)
                ->where('counts.visible', 2)->where('counts.checkoutReady', 2)->where('counts.saleReady', 0)->where('counts.conditionalDelivery', 0)
                ->where('checks.delivery.ready', false));

        config(['clubarr.commerce_sandbox_fulfilment' => true]);
        $this->get(self::URL)->assertInertia(fn ($page) => $page->where('counts.checkoutReady', 2)->where('counts.saleReady', 1)->where('counts.conditionalDelivery', 1)->where('checks.delivery.ready', false));
    }

    public function test_off_and_unconfigured_states_are_visible_to_authorized_admins(): void
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '', 'commerce_storefront_open' => '0']);
        $this->get(self::URL)->assertOk()->assertInertia(fn ($page) => $page->where('state', 'off')->where('checks.commerce.ready', false));

        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_storefront_open' => '1']);
        $this->get(self::URL)->assertOk()->assertInertia(fn ($page) => $page->where('state', 'unconfigured')->where('requestedOpen', true));
    }

    public function test_read_only_staff_get_diagnostics_without_management_links(): void
    {
        StaffRole::query()->forceCreate(['key' => 'commerce-reader', 'name' => 'Reader', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'commerce-reader']));
        $this->get(self::URL)->assertOk()->assertInertia(fn ($page) => $page
            ->where('checks.commerce.url', null)->where('checks.gateway.url', null)->where('checks.legal.url', null)
            ->where('checks.products.url', '/admin/commerce/products')->where('settingsUrl', null)->where('testCenterUrl', null));
        $this->postJson(self::URL, ['open' => true])->assertForbidden();
    }

    public function test_ordinary_members_and_unrelated_staff_cannot_read_control_center(): void
    {
        $this->actingAs(User::factory()->create())->get(self::URL)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'support']))->get(self::URL)->assertForbidden();
    }
}
