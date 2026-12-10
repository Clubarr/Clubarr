<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionRedemption;
use App\Commerce\Promotions\Promotions;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/** F6-1 (revision 4 §4.6, R10): evaluation, atomic reservation, redemption on payment and release. */
class PromotionsTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Price $price;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->price = $this->price('access', 10_000);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function price(string $kind, int $amount, string $currency = 'DKK'): Price
    {
        $product = new Product(['name' => 'P'.uniqid(), 'visible' => 'members']);
        $product->kind = $kind;
        $product->save();

        return $product->prices()->create(['currency' => $currency, 'amount_minor' => $amount, 'tax_mode' => 'inclusive', 'interval' => $kind === 'subscription' ? 'month' : null]);
    }

    /** @param array<string, mixed> $attributes */
    private function promotion(array $attributes = [], string $code = 'SAVE10'): Promotion
    {
        $promotion = Promotion::query()->create($attributes + ['name' => 'Ten', 'kind' => 'percent', 'value' => 10, 'audience' => 'all', 'active' => true]);
        $promotion->codes()->create(['code' => $code]);

        return $promotion;
    }

    private function order(?User $member = null, string $status = 'pending'): Order
    {
        return Order::query()->create(['user_id' => ($member ?? $this->member)->id, 'status' => $status, 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 10_000, 'discount_minor' => 0, 'total_minor' => 10_000, 'gateway_account_id' => $this->account->id, 'checkout_ref' => 'fake_'.uniqid(),
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => $this->price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'],
            'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
    }

    private function refused(callable $call): void
    {
        try {
            $call();
            $this->fail('expected the generic refusal');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('This code is not valid.', $e->getMessage(), 'R10: one generic message');
        }
    }

    public function test_percent_and_fixed_discounts_are_computed_on_the_server_and_codes_are_case_insensitive(): void
    {
        $this->promotion();
        $quote = app(Promotions::class)->evaluate(' save10 ', $this->price, 2, $this->member);
        $this->assertSame([2_000, 'DKK'], [$quote->discount->minor, $quote->discount->currency]);
        $this->assertSame(['percent', 10, 'SAVE10', 2_000], [$quote->snapshot['kind'], $quote->snapshot['value'], $quote->snapshot['code'], $quote->snapshot['discount_minor']]);

        $this->promotion(['name' => 'Fixed', 'kind' => 'fixed', 'value' => 2_500, 'currency' => 'DKK'], 'TWENTYFIVE');
        $this->assertSame(2_500, app(Promotions::class)->evaluate('twentyfive', $this->price, 1, $this->member)->discount->minor);
    }

    public function test_every_failure_gives_the_same_generic_refusal(): void
    {
        $promotions = app(Promotions::class);
        $this->refused(fn () => $promotions->evaluate('NOPE', $this->price, 1, $this->member));
        $this->promotion(['active' => false], 'OFF');
        $this->refused(fn () => $promotions->evaluate('OFF', $this->price, 1, $this->member));
        $this->promotion(['ends_at' => now()->subMinute()], 'OLD');
        $this->refused(fn () => $promotions->evaluate('OLD', $this->price, 1, $this->member));
        $this->promotion(['starts_at' => now()->addDay()], 'SOON');
        $this->refused(fn () => $promotions->evaluate('SOON', $this->price, 1, $this->member));
        $this->promotion(['kind' => 'fixed', 'value' => 500, 'currency' => 'EUR'], 'EURO');
        $this->refused(fn () => $promotions->evaluate('EURO', $this->price, 1, $this->member));
        $this->promotion(['applies_to' => [$this->price('access', 500)->product_id]], 'OTHER');
        $this->refused(fn () => $promotions->evaluate('OTHER', $this->price, 1, $this->member));
        $this->promotion([], 'SUB');
        $this->refused(fn () => $promotions->evaluate('SUB', $this->price('subscription', 4_900), 1, $this->member)); // first-period mapping unverified
        $this->promotion(['kind' => 'percent', 'value' => 100], 'FREE');
        $this->refused(fn () => $promotions->evaluate('FREE', $this->price, 1, $this->member)); // zero-total waits for R6
    }

    public function test_new_customer_promotions_need_no_paid_order_and_no_subscription(): void
    {
        $this->promotion(['audience' => 'new_customers'], 'WELCOME');
        $this->assertSame(1_000, app(Promotions::class)->evaluate('WELCOME', $this->price, 1, $this->member)->discount->minor);
        $this->order(status: 'paid');
        $this->refused(fn () => app(Promotions::class)->evaluate('WELCOME', $this->price, 1, $this->member));
    }

    public function test_the_cap_and_per_member_limit_hold_and_reservations_are_atomic(): void
    {
        $promotion = $this->promotion(['max_redemptions' => 2, 'per_customer_limit' => 1]);
        $promotions = app(Promotions::class);
        $promotions->reserve($first = $this->order(), $promotions->evaluate('SAVE10', $this->price, 1, $this->member));
        $this->refused(fn () => $promotions->evaluate('SAVE10', $this->price, 1, $this->member)); // per member, counting the reservation
        try {
            $second = User::factory()->create();
            $promotions->reserve($this->order($second), $promotions->evaluate('SAVE10', $this->price, 1, $second));
            $late = User::factory()->create();
            $quote = $promotions->evaluate('SAVE10', $this->price, 1, $late);
            $this->fail('the cap was exceeded');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(2, $promotion->fresh()->redeemed_count);
        $this->assertSame(2, PromotionRedemption::query()->count());
    }

    public function test_redeem_on_payment_and_release_on_expiry_free_the_slot_and_keep_the_snapshot(): void
    {
        $promotion = $this->promotion(['max_redemptions' => 1]);
        $promotions = app(Promotions::class);
        $order = $this->order();
        $promotions->reserve($order, $promotions->evaluate('SAVE10', $this->price, 1, $this->member));
        $promotion->update(['value' => 50, 'name' => 'Edited']);
        $this->assertSame(10, PromotionRedemption::query()->sole()->snapshot['value'], 'the snapshot never follows edits');

        $promotions->release($order);
        $this->assertSame(['released', 0], [PromotionRedemption::query()->sole()->status, $promotion->fresh()->redeemed_count]);
        $promotions->release($order); // idempotent
        $this->assertSame(0, $promotion->fresh()->redeemed_count);

        $paid = $this->order(User::factory()->create());
        $promotions->reserve($paid, $promotions->evaluate('SAVE10', $this->price, 1, $paid->buyer));
        $promotions->redeem($paid);
        $promotions->release($paid); // a redeemed promotion is never released
        $this->assertSame(['redeemed', 1], [PromotionRedemption::query()->where('order_id', $paid->id)->sole()->status, $promotion->fresh()->redeemed_count]);
    }

    public function test_expired_orders_release_their_reservation(): void
    {
        config(['clubarr.commerce_fake_gateway' => true]);
        $promotion = $this->promotion(['max_redemptions' => 1]);
        $order = $this->order();
        app(Promotions::class)->reserve($order, app(Promotions::class)->evaluate('SAVE10', $this->price, 1, $this->member));
        Order::query()->whereKey($order->id)->update(['expires_at' => now()->subMinute(), 'checkout_ref' => null]);
        $this->artisan('clubarr:commerce-expire-orders');
        $this->assertSame('expired', $order->fresh()->status);
        $this->assertSame(['released', 0], [PromotionRedemption::query()->sole()->status, $promotion->fresh()->redeemed_count]);
    }
}
