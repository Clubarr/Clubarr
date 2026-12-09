<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Security\CheckoutAbuse;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class CheckoutAbuseTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_rate_limit_is_per_member_and_records_repeated_denials(): void
    {
        $member = User::factory()->create();
        $guard = app(CheckoutAbuse::class);
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($guard->allow($member, '192.0.2.1'));
        }
        $this->assertFalse($guard->allow($member, '192.0.2.2'));
        $this->assertFalse($guard->allow($member, '192.0.2.3'));
        $this->assertFalse($guard->allow($member, '192.0.2.4'));
        $this->assertDatabaseHas('security_events', ['user_id' => $member->id, 'rule' => 'commerce_checkout_abuse', 'status' => SecurityEvent::OPEN]);
        $this->assertDatabaseCount('security_events', 1);
        $this->assertTrue($guard->allow(User::factory()->create(), '192.0.2.1'));
        $this->travel(61)->seconds();
        $this->assertTrue($guard->allow($member, '192.0.2.1'));
    }

    public function test_shared_ip_is_limited_across_different_members(): void
    {
        $guard = app(CheckoutAbuse::class);
        for ($i = 0; $i < 20; $i++) {
            $this->assertTrue($guard->allow(User::factory()->create(), '192.0.2.99'));
        }
        $this->assertFalse($guard->allow(User::factory()->create(), '192.0.2.99'));
        $this->assertTrue($guard->allow(User::factory()->create(), '192.0.2.100'));
    }

    public function test_pending_order_cap_ignores_terminal_orders_and_blocks_new_ones(): void
    {
        $member = User::factory()->create();
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test account']);
        $guard = app(CheckoutAbuse::class);
        $orders = [];
        foreach (['expired', 'pending', 'requires_action', 'pending'] as $status) {
            $guard->assertPendingCapacity($member);
            $orders[] = Order::query()->create([
                'user_id' => $member->id, 'status' => $status, 'payment_source' => 'gateway',
                'billing_snapshot' => ['country' => 'DK'], 'tax_snapshot' => ['mode' => 'none'], 'snapshot' => [],
                'currency' => 'DKK', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0,
                'total_minor' => 1000, 'gateway_account_id' => $account->id, 'idempotency_key' => (string) Str::uuid(),
            ]);
        }
        try {
            $guard->assertPendingCapacity($member);
            $this->fail('Pending order cap bypassed.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('commerce_orders', 4);
        }
        $orders[1]->update(['status' => 'expired']);
        $guard->assertPendingCapacity($member);
    }
}
