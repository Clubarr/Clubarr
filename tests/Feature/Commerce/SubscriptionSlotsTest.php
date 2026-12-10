<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionSlots;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class SubscriptionSlotsTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private ProductLine $line;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['commerce_enabled' => '1']);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->line = ProductLine::query()->create(['name' => 'Plans']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function order(?ProductLine $line): Order
    {
        $product = Product::query()->forceCreate(['name' => 'Monthly', 'kind' => 'subscription', 'product_line_id' => $line?->id, 'visible' => 'members']);
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4900, 'tax_mode' => 'inclusive', 'interval' => 'month']);
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4900, 'discount_minor' => 0, 'total_minor' => 4900, 'gateway_account_id' => $this->account->id,
            'idempotency_key' => (string) Str::uuid(), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'],
            'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 4900, 'kind' => 'subscription']);

        return $order;
    }

    public function test_same_order_reserves_one_pending_subscription_without_contacting_provider(): void
    {
        $order = $this->order($this->line);
        $slots = app(SubscriptionSlots::class);
        $first = $slots->reserve($order);
        $second = $slots->reserve($order);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, $second->active_slot);
        $this->assertSame('pending', $second->status);
        $this->assertNull($second->provider_subscription_ref);
        $this->assertDatabaseCount('commerce_subscriptions', 1);
    }

    public function test_second_order_in_same_line_is_refused_without_leaving_a_subscription(): void
    {
        $slots = app(SubscriptionSlots::class);
        $slots->reserve($this->order($this->line));
        $second = $this->order($this->line);
        try {
            $slots->reserve($second);
            $this->fail('A second subscription held the same slot.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('commerce_subscriptions', 1);
        }
    }

    public function test_different_product_line_has_its_own_slot(): void
    {
        $slots = app(SubscriptionSlots::class);
        $slots->reserve($this->order($this->line));
        $second = $slots->reserve($this->order(ProductLine::query()->create(['name' => 'Another line'])));
        $this->assertSame(1, $second->active_slot);
        $this->assertSame(2, Subscription::query()->where('active_slot', 1)->count());
    }

    public function test_missing_product_line_cannot_bypass_nullable_unique_index(): void
    {
        $order = $this->order(null);
        $this->expectException(InvalidArgumentException::class);
        app(SubscriptionSlots::class)->reserve($order);
    }

    public function test_expired_order_cannot_reserve_a_slot(): void
    {
        $order = $this->order($this->line);
        $order->update(['expires_at' => now()->subMinute()]);
        $this->expectException(InvalidArgumentException::class);
        app(SubscriptionSlots::class)->reserve($order);
    }
}
