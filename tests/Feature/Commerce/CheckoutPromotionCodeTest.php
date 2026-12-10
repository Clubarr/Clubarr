<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionRedemption;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The checkout code field: a preview that reserves nothing, a generic refusal (R10), rate limits, and the code on the order. */
class CheckoutPromotionCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Price $price;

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
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'whsec_x1234567890', 'merchant_ref' => 'fake-merchant']);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $product = new Product(['name' => 'Access pass', 'visible' => 'members', 'eligibility' => ['audience' => 'all', 'max_per_member' => null, 'groups' => []]]);
        $product->kind = 'access';
        $product->save();
        $this->price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12_500, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($this->member)->post('/store/billing-profile', ['name' => 'Anna', 'line1' => 'Main 1', 'postal_code' => '8000', 'city' => 'Aarhus', 'country' => 'dk']);
        $promotion = Promotion::query()->create(['name' => 'Twenty', 'kind' => 'percent', 'value' => 20, 'max_redemptions' => 5]);
        $promotion->codes()->create(['code' => 'SAVE20']);
    }

    public function test_the_preview_shows_the_discount_without_reserving_and_refuses_generically(): void
    {
        $this->get("/store/checkout/{$this->price->public_id}")->assertInertia(fn ($p) => $p->where('promotionsAvailable', true));
        $this->postJson("/store/checkout/{$this->price->public_id}/promotion", ['code' => ' save20 '])->assertOk()
            ->assertExactJson(['code' => 'SAVE20', 'discount' => '25.00', 'subtotal' => '125.00', 'tax' => null, 'total' => '100.00', 'currency' => 'DKK']);
        $this->assertSame(0, PromotionRedemption::query()->count());
        $this->assertSame(0, Promotion::query()->sole()->redeemed_count);

        $this->postJson("/store/checkout/{$this->price->public_id}/promotion", ['code' => 'NOPE'])->assertStatus(422)->assertJson(['message' => 'This code is not valid.']);
        $this->postJson("/store/checkout/{$this->price->public_id}/promotion", ['code' => '<script>'])->assertStatus(422)->assertJson(['message' => 'This code is not valid.']);
    }

    public function test_paying_with_a_code_puts_the_discount_on_the_order(): void
    {
        $consents = array_map(fn (array $v) => $v['hash'], app(ConsentVersions::class)->current());
        $this->post("/store/checkout/{$this->price->public_id}", ['accepted' => $consents, 'request_key' => 'k-1', 'promotion_code' => 'save20']);
        $order = Order::query()->sole();
        $this->assertSame([12_500, 2_500, 10_000, 'SAVE20'], [$order->subtotal_minor, $order->discount_minor, $order->total_minor, $order->snapshot['promotion']['code']]);
        $this->assertSame('reserved', PromotionRedemption::query()->sole()->status);
    }

    public function test_an_invalid_code_at_payment_creates_no_order_and_names_the_field(): void
    {
        $consents = array_map(fn (array $v) => $v['hash'], app(ConsentVersions::class)->current());
        $this->post("/store/checkout/{$this->price->public_id}", ['accepted' => $consents, 'request_key' => 'k-2', 'promotion_code' => 'WRONG'])
            ->assertSessionHasErrors(['promotion_code' => 'This code is not valid.']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_code_checks_are_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson("/store/checkout/{$this->price->public_id}/promotion", ['code' => 'GUESS'.$i]);
        }
        $this->postJson("/store/checkout/{$this->price->public_id}/promotion", ['code' => 'SAVE20'])->assertStatus(429);
    }

    public function test_codes_sent_with_the_payment_share_the_same_budget(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson("/store/checkout/{$this->price->public_id}/promotion", ['code' => 'GUESS'.$i]);
        }
        $consents = array_map(fn (array $v) => $v['hash'], app(ConsentVersions::class)->current());
        $this->post("/store/checkout/{$this->price->public_id}", ['accepted' => $consents, 'request_key' => 'k-3', 'promotion_code' => 'SAVE20'])
            ->assertSessionHasErrors(['promotion_code' => 'Too many attempts. Wait a minute and try again.']);
        $this->assertSame(0, Order::query()->count());
    }
}
