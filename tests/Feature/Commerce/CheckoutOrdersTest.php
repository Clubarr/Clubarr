<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\CheckoutOrders;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionRedemption;
use App\Models\MemberGroup;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class CheckoutOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private string $priceId;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        $this->buyer = User::factory()->create(['email_verified_at' => now()]);
        BillingProfile::query()->create(['user_id' => $this->buyer->id, 'name' => 'Buyer', 'country' => 'DK']);
        $settings = ['commerce_enabled' => '1', 'commerce_storefront_open' => '1', 'commerce_currency' => 'DKK'];
        foreach (['terms', 'refund', 'privacy'] as $document) {
            $page = SitePage::query()->create(['title' => $document, 'slug' => $document, 'body' => 'Version one', 'published' => true]);
            $settings['commerce_legal_'.$document.'_page'] = (string) $page->id;
        }
        app(SiteSettings::class)->set($settings);
        $product = Product::query()->forceCreate(['kind' => 'credits', 'name' => 'Request pack', 'credits' => 5, 'active' => true, 'visible' => 'public']);
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12500, 'tax_mode' => 'inclusive', 'active' => true]);
        $this->priceId = $price->public_id;
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true]);
        $this->account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
    }

    private function versions(): array
    {
        return array_map(fn (array $version) => $version['hash'], app(ConsentVersions::class)->current());
    }

    private function create(array $versions, ?string $key = null, int $quantity = 1, ?string $promotionCode = null): Order
    {
        return app(CheckoutOrders::class)->create($this->buyer, $this->priceId, $quantity, $this->account->public_id, $versions, $key ?? (string) Str::uuid(), '192.0.2.1', promotionCode: $promotionCode);
    }

    public function test_plugin_managed_checkout_requires_the_extension_even_when_settings_are_open(): void
    {
        app(SiteSettings::class)->set(['internal_commerce_plugin_setup' => '1']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The storefront is closed.');
        $this->create($this->versions());
    }

    public function test_order_is_priced_and_created_with_consents_in_one_transaction(): void
    {
        $versions = $this->versions();
        $order = $this->create($versions, quantity: 2);
        $this->assertSame(25000, $order->total_minor);
        $this->assertSame('pending', $order->status);
        $this->assertSame('gateway', $order->payment_source);
        $this->assertSame($this->account->id, $order->gateway_account_id);
        $this->assertSame(2, $order->items()->firstOrFail()->quantity);
        $this->assertDatabaseCount('commerce_consents', 3);
        $this->assertDatabaseHas('commerce_consents', ['order_id' => $order->id, 'document' => 'terms', 'version_hash' => $versions['terms']]);
        $this->assertNotSame('192.0.2.1', DB::table('commerce_consents')->where('order_id', $order->id)->value('ip_hash'));
        SitePage::query()->where('slug', 'terms')->update(['body' => 'Version two']);
        $this->assertSame($versions['terms'], DB::table('commerce_consents')->where('document', 'terms')->value('version_hash'));
    }

    private function promotion(): Promotion
    {
        $promotion = Promotion::query()->create(['name' => 'Ten percent', 'kind' => 'percent', 'value' => 10, 'audience' => 'all', 'active' => true, 'max_redemptions' => 1]);
        $promotion->codes()->create(['code' => 'SAVE10']);

        return $promotion;
    }

    public function test_promotion_discount_is_snapshotted_reserved_and_idempotent(): void
    {
        $promotion = $this->promotion();
        $order = $this->create($this->versions(), 'discount', promotionCode: ' save10 ');
        $this->assertSame([12500, 1250, 11250], [$order->subtotal_minor, $order->discount_minor, $order->total_minor]);
        $this->assertSame('SAVE10', $order->snapshot['promotion']['code']);
        $this->assertSame('reserved', PromotionRedemption::query()->sole()->status);
        $this->assertSame($order->id, $this->create($this->versions(), 'discount', promotionCode: 'SAVE10')->id);
        $this->assertSame(1, $promotion->fresh()->redeemed_count);
        $this->assertDatabaseCount('commerce_orders', 1);

        $this->expectException(InvalidArgumentException::class);
        $this->create($this->versions(), 'discount');
    }

    public function test_invalid_promotion_or_invalid_consent_never_leaves_an_order_or_reservation(): void
    {
        $promotion = $this->promotion();
        foreach ([['code' => 'INVALID', 'versions' => $this->versions()], ['code' => 'SAVE10', 'versions' => []]] as $attempt) {
            try {
                $this->create($attempt['versions'], promotionCode: $attempt['code']);
                $this->fail('Invalid checkout accepted.');
            } catch (InvalidArgumentException) {
                $this->assertDatabaseCount('commerce_orders', 0);
                $this->assertDatabaseCount('commerce_promotion_redemptions', 0);
                $this->assertSame(0, $promotion->fresh()->redeemed_count);
            }
        }
    }

    public function test_promotion_cap_is_enforced_at_checkout(): void
    {
        $promotion = $this->promotion();
        $this->create($this->versions(), promotionCode: 'SAVE10');
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->create($this->versions(), promotionCode: 'SAVE10');
        } finally {
            $this->assertDatabaseCount('commerce_orders', 1);
            $this->assertSame(1, $promotion->fresh()->redeemed_count);
        }
    }

    public function test_stale_or_missing_consent_refuses_the_whole_order(): void
    {
        $versions = $this->versions();
        SitePage::query()->where('slug', 'terms')->update(['body' => 'Version two']);
        try {
            $this->create($versions);
            $this->fail('Stale consent accepted.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('commerce_orders', 0);
            $this->assertDatabaseCount('commerce_consents', 0);
        }
        $this->expectException(InvalidArgumentException::class);
        $this->create([]);
    }

    public function test_repeated_request_is_idempotent_but_changed_quantity_is_refused(): void
    {
        $key = (string) Str::uuid();
        $versions = $this->versions();
        $order = $this->create($versions, $key);
        $this->assertSame($order->id, $this->create($versions, $key)->id);
        $this->assertDatabaseCount('commerce_orders', 1);
        $this->expectException(InvalidArgumentException::class);
        $this->create($versions, $key, 2);
    }

    public function test_closed_storefront_does_not_create_orders(): void
    {
        $versions = $this->versions();
        app(SiteSettings::class)->set(['commerce_storefront_open' => '0']);
        $this->expectException(InvalidArgumentException::class);
        $this->create($versions);
    }

    public function test_disabled_fake_gateway_is_refused(): void
    {
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->expectException(InvalidArgumentException::class);
        $this->create($this->versions());
    }

    public function test_hidden_product_is_not_purchasable(): void
    {
        Product::query()->update(['visible' => 'hidden']);
        $this->expectException(InvalidArgumentException::class);
        $this->create($this->versions());
    }

    public function test_group_restricted_products_require_membership_in_an_allowed_group(): void
    {
        $group = MemberGroup::query()->create(['name' => 'Premium', 'color' => 'primary']);
        Product::query()->firstOrFail()->update(['eligibility' => ['audience' => 'all', 'groups' => [$group->id]]]);
        try {
            $this->create($this->versions());
            $this->fail('Group restriction bypassed.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('commerce_orders', 0);
        }

        $this->buyer->groups()->attach($group->id);
        $this->assertSame('pending', $this->create($this->versions())->status);
    }

    public function test_new_customer_offer_cannot_be_used_after_a_successful_purchase(): void
    {
        Product::query()->firstOrFail()->update(['eligibility' => ['audience' => 'new']]);
        $order = $this->create($this->versions());
        $order->update(['status' => 'fulfilled']);
        $this->expectException(InvalidArgumentException::class);
        $this->create($this->versions());
    }

    public function test_existing_customer_offer_requires_prior_membership_or_purchase(): void
    {
        Product::query()->firstOrFail()->update(['eligibility' => ['audience' => 'existing']]);
        try {
            $this->create($this->versions());
            $this->fail('New customer accepted an existing customer offer.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('commerce_orders', 0);
        }

        Product::query()->firstOrFail()->update(['eligibility' => ['audience' => 'all']]);
        $this->create($this->versions())->update(['status' => 'fulfilled']);
        Product::query()->firstOrFail()->update(['eligibility' => ['audience' => 'existing']]);
        $this->assertSame('pending', $this->create($this->versions())->status);
    }

    public function test_pending_orders_count_toward_the_member_purchase_limit(): void
    {
        Product::query()->firstOrFail()->update(['eligibility' => ['audience' => 'all', 'max_per_member' => 2]]);
        $this->create($this->versions(), quantity: 2);
        $this->expectException(InvalidArgumentException::class);
        $this->create($this->versions());
    }
}
