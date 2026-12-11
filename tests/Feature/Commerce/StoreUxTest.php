<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductAvailability;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\ConsentVersions;
use App\Models\Invitation;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreUxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_sandbox_fulfilment' => true, 'clubarr.commerce_fake_gateway' => true]);
        $settings = ['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1'];
        foreach (ConsentVersions::DOCUMENTS as $doc) {
            $page = SitePage::query()->create(['title' => ucfirst($doc), 'slug' => $doc, 'body' => 'Text.', 'published' => true]);
            $settings["commerce_legal_{$doc}_page"] = (string) $page->id;
        }
        app(SiteSettings::class)->set($settings);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $this->account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
    }

    private function product(string $kind, ?int $amount = 12_500, array $extra = []): Product
    {
        $product = new Product($extra + ['name' => ucfirst($kind).' product', 'visible' => 'members', 'eligibility' => ['audience' => 'all', 'max_per_member' => null, 'groups' => []]]);
        $product->kind = $kind;
        $product->save();
        if ($amount !== null) {
            $product->prices()->create(['currency' => 'DKK', 'amount_minor' => $amount, 'tax_mode' => 'inclusive',
                'access_days' => $kind === 'access' ? 30 : null, 'interval' => $kind === 'subscription' ? 'month' : null]);
        }

        return $product;
    }

    private function storeUrl(User $user): ?string
    {
        $this->actingAs($user);

        return StudioLayout::for($user, 'store')['urls']['store'] ?? null;
    }

    public function test_commerce_off_keeps_the_store_invisible(): void
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '']);
        $this->assertNull($this->storeUrl($this->member));
        $this->actingAs($this->member)->get('/store')->assertNotFound();
    }

    public function test_a_closed_store_shows_a_friendly_state_instead_of_404(): void
    {
        app(SiteSettings::class)->set(['commerce_storefront_open' => '0']);
        $this->assertNull($this->storeUrl($this->member));
        $this->actingAs($this->member)->get('/store')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Store')->where('state', 'closed')->where('products', [])->where('reasons', []));
        $price = $this->product('access')->prices()->first();
        $this->get("/store/checkout/{$price->public_id}")->assertRedirect('/store');
    }

    public function test_a_missing_gateway_is_explained_to_admins_and_generic_to_members(): void
    {
        $this->account->forceFill(['enabled' => false])->save();
        $this->assertNull($this->storeUrl($this->member));
        $this->actingAs($this->member)->get('/store')->assertOk()
            ->assertInertia(fn ($page) => $page->where('state', 'unconfigured')->where('reasons', []));
        $this->actingAs($this->admin)->get('/store')->assertOk()
            ->assertInertia(fn ($page) => $page->where('state', 'unconfigured')->where('reasons.0.code', 'no_gateway'));
    }

    public function test_unpublished_legal_pages_make_the_store_unconfigured(): void
    {
        SitePage::query()->update(['published' => false]);
        $this->actingAs($this->admin)->get('/store')
            ->assertInertia(fn ($page) => $page->where('state', 'unconfigured')->where('reasons.0.code', 'legal_missing'));
    }

    public function test_an_open_store_is_in_navigation_and_lists_only_deliverable_products(): void
    {
        $this->product('access');
        $this->product('credits', 5_000, ['credits' => 10]);
        $template = Invitation::query()->forceCreate(['code_hash' => str_repeat('c', 64), 'code_hint' => 'CCCC', 'created_by' => $this->admin->id, 'is_template' => true]);
        $this->product('invitation', 1_000, ['invitation_template_id' => $template->id]);
        $this->product('access', null, ['name' => 'No price yet']);

        $this->assertSame('/store', parse_url((string) $this->storeUrl($this->member), PHP_URL_PATH));
        // Credits have no delivery engine yet (F7), so they are not sold; invitations neither (F8).
        $this->actingAs($this->member)->get('/store')->assertOk()->assertInertia(fn ($page) => $page->where('state', 'open')->has('products', 1)
            ->where('products.0.kind', 'access')->where('products.0.prices.0.taxLabel', 'incl. tax')->where('products.0.prices.0.term', '30 days of access')
            ->where('canBuy', true)->where('sandbox', true));
    }

    public function test_admin_preview_shows_why_products_are_not_for_sale_but_cannot_buy(): void
    {
        $this->product('access');
        $this->product('subscription', 4_900);
        $this->product('access', null, ['name' => 'No price yet']);
        $this->product('access', 10, ['name' => 'Too cheap']);

        $this->actingAs($this->admin)->get('/store')->assertOk()->assertInertia(fn ($page) => $page->where('canBuy', false)
            ->where('testCenterUrl', '/admin/commerce/settings/test-center')->where('notForSale', fn ($items) => collect($items)->pluck('reasons.0.code')->sort()->values()->all() === ['gateway', 'no_price', 'unsupported_kind']));

        $price = Price::query()->where('amount_minor', 12_500)->firstOrFail();
        $this->get("/store/checkout/{$price->public_id}")->assertOk()->assertInertia(fn ($page) => $page->component('StoreCheckout')->where('canBuy', false)->where('testCenterUrl', '/admin/commerce/settings/test-center'));
        $this->actingAs($this->member)->get('/store')->assertInertia(fn ($page) => $page->where('testCenterUrl', null));
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->actingAs($this->admin)->get('/store')->assertInertia(fn ($page) => $page->where('testCenterUrl', null));
    }

    public function test_a_direct_link_to_an_unsellable_price_explains_the_reason(): void
    {
        $price = $this->product('subscription', 4_900)->prices()->first();
        $this->actingAs($this->member)->get("/store/checkout/{$price->public_id}")
            ->assertRedirect('/store')->assertSessionHas('problem', 'Subscription products cannot be sold yet.');
        $this->post("/store/checkout/{$price->public_id}", ['accepted' => [], 'request_key' => 'k'])->assertRedirect('/store')
            ->assertSessionHas('problem');
    }

    public function test_the_availability_policy_matches_what_checkout_accepts(): void
    {
        $this->assertSame(['access', 'credits'], ProductAvailability::CHECKOUT_KINDS);
        foreach (array_diff(Product::KINDS, ProductAvailability::CHECKOUT_KINDS) as $kind) {
            $product = new Product(['name' => $kind, 'visible' => 'members']);
            $product->kind = $kind;
            $this->assertContains('unsupported_kind', array_column(app(ProductAvailability::class)->reasons($product), 'code'), $kind);
        }
    }

    public function test_the_admin_products_page_shows_readiness_per_product(): void
    {
        $ready = $this->product('access');
        $this->product('access', null, ['name' => 'No price yet']);
        $this->actingAs($this->admin)->get('/admin/commerce/products')->assertInertia(fn ($page) => $page
            ->where('products', fn ($items) => collect($items)->firstWhere('id', $ready->public_id)['readiness'] === []
                && collect($items)->firstWhere('name', 'No price yet')['readiness'][0]['code'] === 'no_price'));
    }

    public function test_products_without_a_working_delivery_are_not_sold(): void
    {
        $access = $this->product('access');
        $this->product('credits', 5_000, ['credits' => 10]);
        config(['clubarr.commerce_sandbox_fulfilment' => false]);

        $this->actingAs($this->member)->get('/store')->assertInertia(fn ($page) => $page->where('products', []));
        $price = $access->prices()->first();
        $this->get("/store/checkout/{$price->public_id}")->assertRedirect('/store')->assertSessionHas('problem', 'Access pass purchases cannot be delivered yet.');

        $this->actingAs($this->admin)->get('/admin/commerce/products')->assertInertia(fn ($page) => $page
            ->where('products', fn ($items) => collect($items)->every(fn ($p) => $p['checkoutReady'] === true && $p['deliveryReady'] === false
                && collect($p['readiness'])->pluck('code')->all() === ['no_delivery'])));
    }

    public function test_delivery_capability_per_kind(): void
    {
        $availability = app(ProductAvailability::class);
        $this->assertTrue($availability->deliverable('access'));
        $this->assertFalse($availability->deliverable('credits'), 'request credits wait for the credit engine (F7)');
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->assertFalse($availability->deliverable('access'), 'sandbox delivery runs only with the test gateway');
    }
}
