<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\ConsentVersions;
use App\Models\SiteImage;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StorePresentationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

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
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        SiteImage::query()->create(['name' => 'Cinema', 'key' => 'cinemacinemacinemacinema', 'type' => 'image/png', 'width' => 10, 'height' => 10, 'body' => base64_encode('x')]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
    }

    private function product(array $attributes, int $amount = 12_500): Product
    {
        $product = new Product($attributes + ['visible' => 'members', 'eligibility' => ['audience' => 'all', 'max_per_member' => null, 'groups' => []]]);
        $product->kind = 'access';
        $product->save();
        $product->prices()->create(['currency' => 'DKK', 'amount_minor' => $amount, 'tax_mode' => 'inclusive', 'access_days' => 30]);

        return $product;
    }

    public function test_admin_sets_image_category_and_featured(): void
    {
        $this->actingAs($this->admin)->post('/admin/commerce/products', ['kind' => 'access', 'name' => 'Pass', 'visible' => 'members', 'audience' => 'all',
            'image_key' => 'cinemacinemacinemacinema', 'category' => 'Memberships', 'featured' => true])->assertSessionHasNoErrors();
        $product = Product::query()->firstOrFail();
        $this->assertSame(['cinemacinemacinemacinema', 'Memberships', true], [$product->image_key, $product->category, $product->featured]);

        $this->post('/admin/commerce/products', ['kind' => 'access', 'name' => 'Bad', 'visible' => 'members', 'audience' => 'all', 'image_key' => 'missing'])
            ->assertSessionHasErrors('image_key');
        $this->get('/admin/commerce/products')->assertInertia(fn ($page) => $page->where('images.0.key', 'cinemacinemacinemacinema')->where('categories', ['Memberships']));
    }

    public function test_the_store_shows_images_categories_and_featured_first(): void
    {
        $this->product(['name' => 'Basic', 'category' => 'Memberships']);
        $this->product(['name' => 'Premium', 'category' => 'Memberships', 'featured' => true, 'image_key' => 'cinemacinemacinemacinema']);
        $this->actingAs($this->member)->get('/store')->assertInertia(fn ($page) => $page
            ->where('products.0.name', 'Premium')->where('products.0.featured', true)->where('products.0.image', url('/site-images/cinemacinemacinemacinema'))
            ->where('products.1.name', 'Basic')->where('products.1.image', null)->where('categories', ['Memberships']));
    }

    public function test_product_detail_with_line_comparison(): void
    {
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $basic = $this->product(['name' => 'Basic', 'product_line_id' => $line->id, 'rank' => 1, 'description' => 'One screen']);
        $this->product(['name' => 'Premium', 'product_line_id' => $line->id, 'rank' => 2], 19_900);
        $this->product(['name' => 'Hidden tier', 'product_line_id' => $line->id, 'rank' => 3, 'visible' => 'hidden']);

        $this->actingAs($this->member)->get("/store/{$basic->public_id}")->assertOk()->assertInertia(fn ($page) => $page->component('StoreProduct')
            ->where('product.name', 'Basic')->where('product.description', 'One screen')->where('product.prices.0.amount', '125.00')
            ->has('compare', 2)->where('compare.0.name', 'Basic')->where('compare.1.name', 'Premium')->where('compare.1.prices.0.amount', '199.00'));
    }

    public function test_store_and_comparison_batch_price_queries_without_exposing_other_prices(): void
    {
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $basic = $this->product(['name' => 'Basic', 'product_line_id' => $line->id, 'rank' => 1]);
        $basic->prices()->create(['currency' => 'EUR', 'amount_minor' => 1, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $basic->prices()->create(['currency' => 'DKK', 'amount_minor' => 1, 'active' => false, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $basic->prices()->create(['currency' => 'DKK', 'amount_minor' => 10, 'tax_mode' => 'inclusive', 'access_days' => 30]);

        for ($rank = 2; $rank <= 22; $rank++) {
            $this->product(['name' => "Plan {$rank}", 'product_line_id' => $line->id, 'rank' => $rank]);
        }

        $this->actingAs($this->member);
        foreach (['/store' => 'products', "/store/{$basic->public_id}" => 'compare'] as $url => $list) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->has($list, 22)
                    ->where("{$list}.0.name", 'Basic')->has("{$list}.0.prices", 1)
                    ->where("{$list}.0.prices.0.amount", '125.00'));
                $priceQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'commerce_prices'));
                $this->assertLessThanOrEqual(2, $priceQueries->count(), $url);
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    public function test_detail_of_an_unsellable_product_redirects_with_the_reason(): void
    {
        $hidden = $this->product(['name' => 'Secret', 'visible' => 'hidden']);
        $this->actingAs($this->member)->get("/store/{$hidden->public_id}")->assertRedirect('/store')->assertSessionHas('problem');
        app(SiteSettings::class)->set(['commerce_enabled' => '']);
        $this->get("/store/{$hidden->public_id}")->assertNotFound();
    }

    public function test_the_builder_saves_a_draft_that_is_published_separately(): void
    {
        $this->actingAs($this->admin)->post('/admin/commerce/products', ['kind' => 'access', 'name' => 'Draft pass', 'visible' => 'members', 'audience' => 'all', 'active' => false])
            ->assertSessionHasNoErrors();
        $draft = Product::query()->where('name', 'Draft pass')->firstOrFail();
        $this->assertFalse($draft->active);
        $draft->prices()->create(['currency' => 'DKK', 'amount_minor' => 5_000, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $this->actingAs($this->member)->get('/store')->assertInertia(fn ($page) => $page->where('products', []));

        $this->actingAs($this->admin)->post("/admin/commerce/products/{$draft->public_id}/publish", ['active' => true])->assertSessionHasNoErrors();
        $this->assertTrue($draft->fresh()->active);
        $this->actingAs($this->member)->get('/store')->assertInertia(fn ($page) => $page->where('products.0.name', 'Draft pass'));

        $this->actingAs($this->admin)->post("/admin/commerce/products/{$draft->public_id}/publish", ['active' => false]);
        $this->assertFalse($draft->fresh()->active);
        $draft->forceFill(['archived_at' => now()])->save();
        $this->post("/admin/commerce/products/{$draft->public_id}/publish", ['active' => true])->assertSessionHasErrors('product');
    }
}
