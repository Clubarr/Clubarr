<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Catalogue;
use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\CommerceMode;
use App\Commerce\Support\Money;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\AdminNavigation;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CatalogueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '0']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function product(array $overrides = []): Product
    {
        $this->actingAs($this->admin)->post('/admin/commerce/products', $overrides + [
            'kind' => 'access', 'name' => 'Access pass', 'description' => 'Thirty days', 'visible' => 'members', 'audience' => 'all',
        ])->assertSessionHasNoErrors();

        return Product::query()->latest('id')->firstOrFail();
    }

    public function test_the_products_page_exists_only_while_commerce_is_enabled(): void
    {
        $this->actingAs($this->admin)->get('/admin/commerce/products')->assertOk()
            ->assertInertia(fn ($page) => $page->component('CommerceProducts')->where('currency', 'DKK')->where('storefrontOpen', false));
        $this->assertArrayHasKey('commerce-products', AdminNavigation::links($this->admin));

        app(SiteSettings::class)->set(['commerce_enabled' => '0']);
        $this->get('/admin/commerce/products')->assertNotFound();
        $this->assertArrayNotHasKey('commerce-products', AdminNavigation::links($this->admin));
        $this->assertArrayHasKey('commerce-settings', AdminNavigation::links($this->admin));
    }

    public function test_view_permission_reads_and_catalogue_permission_changes(): void
    {
        StaffRole::query()->forceCreate(['key' => 'viewer', 'name' => 'Viewer', 'permissions' => [Permission::COMMERCE_VIEW]]);
        StaffRole::query()->forceCreate(['key' => 'shop', 'name' => 'Shop', 'permissions' => [Permission::COMMERCE_CATALOGUE]]);
        $viewer = User::factory()->create(['is_admin' => true, 'admin_role' => 'viewer']);
        $shop = User::factory()->create(['is_admin' => true, 'admin_role' => 'shop']);

        $this->actingAs($viewer)->get('/admin/commerce/products')->assertOk();
        $this->post('/admin/commerce/products', ['kind' => 'access', 'name' => 'X', 'visible' => 'public', 'audience' => 'all'])->assertForbidden();
        $this->post('/admin/commerce/storefront', ['open' => true])->assertForbidden();

        $this->actingAs($shop)->post('/admin/commerce/product-lines', ['name' => 'Plans'])->assertSessionHasNoErrors();
        $this->assertSame(1, ProductLine::query()->count());
    }

    public function test_storefront_is_opened_and_closed_with_the_catalogue_permission_without_reauthentication(): void
    {
        $this->actingAs($this->admin)->post('/admin/commerce/storefront', ['open' => true])->assertSessionHasNoErrors();
        $this->assertSame(CommerceMode::ACTIVE, app(CommerceMode::class)->mode());
        $this->post('/admin/commerce/storefront', ['open' => false]);
        $this->assertSame(CommerceMode::STOREFRONT_CLOSED, app(CommerceMode::class)->mode());
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.storefront.changed')->exists());
    }

    public function test_settings_no_longer_change_the_storefront(): void
    {
        app(SiteSettings::class)->set(['commerce_storefront_open' => '1']);
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK', 'commerce_storefront_open' => false])
            ->assertSessionHasNoErrors();
        $this->assertSame(CommerceMode::ACTIVE, app(CommerceMode::class)->mode());
    }

    public function test_products_validate_their_kind(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/commerce/products', ['kind' => 'credits', 'name' => 'Credits', 'visible' => 'members', 'audience' => 'all'])->assertSessionHasErrors('credits');
        $this->post('/admin/commerce/products', ['kind' => 'invitation', 'name' => 'Invite', 'visible' => 'members', 'audience' => 'all'])->assertSessionHasErrors('invitation_template_id');

        $normal = Invitation::query()->forceCreate(['code_hash' => str_repeat('a', 64), 'code_hint' => 'AAAA', 'created_by' => $this->admin->id, 'max_uses' => 1]);
        $this->post('/admin/commerce/products', ['kind' => 'invitation', 'name' => 'Invite', 'visible' => 'members', 'audience' => 'all', 'invitation_template_id' => $normal->id])
            ->assertSessionHasErrors('invitation_template_id');
        $template = Invitation::query()->forceCreate(['code_hash' => str_repeat('b', 64), 'code_hint' => 'BBBB', 'created_by' => $this->admin->id, 'max_uses' => 1, 'is_template' => true]);
        $this->post('/admin/commerce/products', ['kind' => 'invitation', 'name' => 'Invite', 'visible' => 'members', 'audience' => 'all', 'invitation_template_id' => $template->id])
            ->assertSessionHasNoErrors();

        $product = Product::query()->where('kind', 'invitation')->firstOrFail();
        $this->assertSame(26, strlen($product->public_id));
        $this->assertSame($this->admin->id, $product->created_by);
    }

    public function test_prices_are_in_the_shop_currency_and_match_the_product_kind(): void
    {
        $access = $this->product();
        $this->post("/admin/commerce/products/{$access->public_id}/prices", ['amount' => '125.00', 'tax_mode' => 'inclusive'])->assertSessionHasErrors('access_days');
        $this->post("/admin/commerce/products/{$access->public_id}/prices", ['amount' => '12.345', 'tax_mode' => 'inclusive', 'access_days' => 30])->assertSessionHasErrors('amount');
        $this->post("/admin/commerce/products/{$access->public_id}/prices", ['amount' => '125', 'tax_mode' => 'inclusive', 'access_days' => 30])->assertSessionHasNoErrors();

        $price = $access->prices()->firstOrFail();
        $this->assertSame(12_500, $price->amount_minor);
        $this->assertSame('DKK', $price->currency);
        $this->assertNull($price->interval);

        $plan = $this->product(['kind' => 'subscription', 'name' => 'Monthly']);
        $this->post("/admin/commerce/products/{$plan->public_id}/prices", ['amount' => '49', 'tax_mode' => 'inclusive'])->assertSessionHasErrors('interval');
        $this->post("/admin/commerce/products/{$plan->public_id}/prices", ['amount' => '49', 'tax_mode' => 'inclusive', 'interval' => 'month', 'interval_count' => 3, 'trial_days' => 7])
            ->assertSessionHasNoErrors();
        $this->assertSame(['month', 3, 7], [$plan->prices()->first()->interval, $plan->prices()->first()->interval_count, $plan->prices()->first()->trial_days]);
    }

    public function test_a_price_is_immutable_and_changing_it_means_a_new_price(): void
    {
        $product = $this->product();
        $this->post("/admin/commerce/products/{$product->public_id}/prices", ['amount' => '100', 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $price = $product->prices()->firstOrFail();

        $this->post("/admin/commerce/prices/{$price->public_id}/deactivate")->assertSessionHasNoErrors();
        $this->assertFalse($price->fresh()->active);

        $this->expectException(LogicException::class);
        $price->fresh()->forceFill(['amount_minor' => 1])->save();
    }

    public function test_a_price_cannot_be_deleted(): void
    {
        $product = $this->product();
        $this->post("/admin/commerce/products/{$product->public_id}/prices", ['amount' => '100', 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $this->expectException(LogicException::class);
        $product->prices()->firstOrFail()->delete();
    }

    public function test_the_shop_currency_is_locked_once_a_price_exists(): void
    {
        $product = $this->product();
        $this->assertFalse(app(Catalogue::class)->currencyLocked());
        $this->post("/admin/commerce/products/{$product->public_id}/prices", ['amount' => '100', 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $this->assertTrue(app(Catalogue::class)->currencyLocked());

        $session = ['clubarr.reauthenticated_at' => now()->getTimestamp()];
        $this->withSession($session)->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'EUR'])
            ->assertSessionHasErrors('commerce_currency');
        $this->assertSame('DKK', app(SiteSettings::class)->get('commerce_currency'));
        $this->withSession($session)->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK'])->assertSessionHasNoErrors();
    }

    public function test_products_and_lines_are_archived_never_deleted(): void
    {
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $product = $this->product(['product_line_id' => $line->id, 'rank' => 2]);
        $this->post("/admin/commerce/products/{$product->public_id}/archive")->assertSessionHasNoErrors();
        $this->assertNotNull($product->fresh()->archived_at);
        $this->assertFalse($product->fresh()->active);
        $this->post("/admin/commerce/products/{$product->public_id}/prices", ['amount' => '1', 'tax_mode' => 'inclusive', 'access_days' => 1])->assertSessionHasErrors('product');

        $this->post("/admin/commerce/product-lines/{$line->id}/archive")->assertSessionHasNoErrors();
        $this->assertNotNull($line->fresh()->archived_at);
        $this->assertSame(1, ProductLine::query()->count());

        $this->expectException(LogicException::class);
        $product->fresh()->delete();
    }

    public function test_products_can_be_edited_but_not_their_kind(): void
    {
        $product = $this->product();
        $this->put("/admin/commerce/products/{$product->public_id}", ['name' => 'Renamed', 'description' => 'New', 'visible' => 'public', 'audience' => 'new', 'max_per_member' => 1, 'kind' => 'credits'])
            ->assertSessionHasNoErrors();
        $fresh = $product->fresh();
        $this->assertSame(['Renamed', 'public', 'access'], [$fresh->name, $fresh->visible, $fresh->kind]);
        $this->assertSame(['audience' => 'new', 'max_per_member' => 1, 'groups' => []], $fresh->eligibility);
    }

    public function test_purchasable_price_and_its_snapshot_for_orders(): void
    {
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $product = $this->product(['kind' => 'subscription', 'name' => 'Monthly', 'product_line_id' => $line->id, 'rank' => 1]);
        $this->post("/admin/commerce/products/{$product->public_id}/prices", ['amount' => '49', 'tax_mode' => 'exclusive', 'interval' => 'month']);
        $price = Price::query()->firstOrFail();
        $catalogue = app(Catalogue::class);

        $this->assertNull($catalogue->purchasablePrice($price->public_id), 'storefront closed');
        app(SiteSettings::class)->set(['commerce_storefront_open' => '1']);
        $found = $catalogue->purchasablePrice($price->public_id);
        $this->assertTrue($found->is($price));
        $this->assertTrue(Money::of(4_900, 'DKK')->equals($found->money()));

        $snapshot = $found->snapshot();
        $this->assertSame([
            'product' => ['public_id' => $product->public_id, 'kind' => 'subscription', 'name' => 'Monthly', 'product_line_id' => $line->id, 'rank' => 1,
                'credits' => null, 'invitation_template_id' => null],
            'price' => ['public_id' => $price->public_id, 'amount_minor' => 4_900, 'currency' => 'DKK', 'tax_mode' => 'exclusive', 'interval' => 'month',
                'interval_count' => 1, 'trial_days' => 0, 'access_days' => null],
        ], $snapshot);

        $this->post("/admin/commerce/prices/{$price->public_id}/deactivate");
        $this->assertNull($catalogue->purchasablePrice($price->public_id), 'inactive price');
    }

    public function test_new_draft_continues_to_price_setup_without_opening_the_shop(): void
    {
        $product = $this->product(['active' => false]);
        $this->assertFalse($product->active);
        $this->get('/admin/commerce/products')->assertOk()->assertInertia(fn ($p) => $p
            ->where('newProductId', $product->public_id)
            ->where('storefrontOpen', false)->where('products.0.active', false)->has('products.0.prices', 0));

        $this->post("/admin/commerce/products/{$product->public_id}/prices", [
            'amount' => '125', 'tax_mode' => 'inclusive', 'access_days' => 30,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($product->fresh()->active);
        $this->assertSame(12500, $product->prices()->sole()->amount_minor);
        $this->assertFalse(app(CommerceMode::class)->purchasesAllowed());
    }
}
