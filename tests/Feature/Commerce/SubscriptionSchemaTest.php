<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionEvents;
use App\Commerce\Support\Money;
use App\Commerce\Support\OutboxItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/** F5 shared schema (revision 4 §4.2, §4.7) and the verified-period contract for the entitlement side. */
class SubscriptionSchemaTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private ProductLine $line;

    private array $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->line = ProductLine::query()->create(['name' => 'Plans']);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members', 'product_line_id' => $this->line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month']);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $account->id, 'idempotency_key' => hash('sha256', 's'),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => []]);
        $this->base = ['user_id' => $this->member->id, 'order_id' => $order->id, 'price_id' => $price->id, 'product_line_id' => $this->line->id,
            'gateway_account_id' => $account->id, 'status' => 'pending'];
    }

    private function subscription(array $extra = []): Subscription
    {
        return Subscription::query()->create($extra + $this->base + ['provider_subscription_ref' => 'sub_'.uniqid()]);
    }

    public function test_a_subscription_has_a_public_id_and_normalised_status(): void
    {
        $sub = $this->subscription();
        $this->assertSame(26, strlen($sub->public_id));
        $this->assertSame('pending', $sub->status);
        $this->assertFalse($sub->cancel_at_period_end);
        $this->assertNull($sub->active_slot);
        $this->expectException(InvalidArgumentException::class);
        $this->subscription(['status' => 'whatever']);
    }

    public function test_one_active_slot_per_member_and_product_line(): void
    {
        $this->subscription(['active_slot' => 1]);
        $this->subscription(); // NULL slots never collide
        $this->expectException(UniqueConstraintViolationException::class);
        $this->subscription(['active_slot' => 1]);
    }

    public function test_provider_reference_is_unique_per_account(): void
    {
        $this->subscription(['provider_subscription_ref' => 'sub_same']);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->subscription(['provider_subscription_ref' => 'sub_same']);
    }

    public function test_a_verified_period_is_published_once_with_amount_and_bounds(): void
    {
        $sub = $this->subscription(['status' => 'active']);
        $start = now()->startOfDay();
        $events = app(SubscriptionEvents::class);
        $this->assertTrue($events->periodPaid($sub, 'in_123', Money::of(4_900, 'DKK'), $start, $start->copy()->addMonth(), trial: false, price: $sub->price));
        $this->assertFalse($events->periodPaid($sub, 'in_123', Money::of(4_900, 'DKK'), $start, $start->copy()->addMonth(), trial: false, price: $sub->price), 'idempotent');

        $item = OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->firstOrFail();
        $this->assertSame(['subscription' => $sub->public_id, 'payment_ref' => 'in_123', 'amount_minor' => 4_900, 'currency' => 'DKK',
            'period_start' => $start->toIso8601String(), 'period_end' => $start->copy()->addMonth()->toIso8601String(), 'trial' => false, 'price' => $sub->price->public_id], $item->payload);
    }

    public function test_status_events_are_versioned_so_a_return_to_an_earlier_status_is_published(): void
    {
        $sub = $this->subscription(['status' => 'active', 'status_version' => 1, 'current_period_end' => now()->addDay()]);
        $events = app(SubscriptionEvents::class);
        $this->assertTrue($events->statusChanged($sub));
        $this->assertFalse($events->statusChanged($sub), 'a retry of the same transition');
        $sub->forceFill(['status' => 'past_due', 'status_version' => 2])->save();
        $this->assertTrue($events->statusChanged($sub));
        $sub->forceFill(['status' => 'active', 'status_version' => 3])->save();
        $this->assertTrue($events->statusChanged($sub), 'active again after past_due');

        $payloads = OutboxItem::query()->where('kind', SubscriptionEvents::STATUS_CHANGED)->orderBy('id')->pluck('payload')->all();
        $this->assertSame([[1, 'active'], [2, 'past_due'], [3, 'active']], array_map(fn ($p) => [$p['version'], $p['status']], $payloads));
        $this->assertSame(['subscription' => $sub->public_id, 'version' => 3, 'status' => 'active', 'cancel_at_period_end' => false,
            'current_period_end' => $sub->current_period_end->toIso8601String()], end($payloads));
    }

    public function test_a_period_must_be_positive_and_in_the_price_currency(): void
    {
        $sub = $this->subscription(['status' => 'active']);
        $this->expectException(InvalidArgumentException::class);
        app(SubscriptionEvents::class)->periodPaid($sub, 'in_1', Money::of(4_900, 'EUR'), now(), now()->addMonth(), trial: false, price: $sub->price);
    }
}
