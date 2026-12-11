<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $buyer, string $status, bool $hold = false): Order
    {
        $account = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'Test account']);

        return Order::query()->create([
            'user_id' => $buyer->id, 'status' => $status, 'payment_source' => 'gateway',
            'billing_snapshot' => ['name' => 'Private Buyer', 'address' => ['line1' => 'Secret address']],
            'tax_snapshot' => ['mode' => 'none'], 'snapshot' => ['product' => ['name' => 'Access']],
            'currency' => 'DKK', 'subtotal_minor' => 10000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 10000,
            'gateway_account_id' => $account->id, 'idempotency_key' => (string) Str::uuid(), 'legal_hold' => $hold,
        ]);
    }

    public function test_open_order_blocks_direct_member_deletion(): void
    {
        $buyer = User::factory()->create();
        $order = $this->order($buyer, 'pending');

        try {
            $buyer->delete();
            $this->fail('Buyer with an open order was deleted.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('users', ['id' => $buyer->id]);
            $this->assertSame($buyer->id, $order->fresh()->user_id);
            $this->assertSame('Private Buyer', $order->fresh()->billing_snapshot['name']);
        }
    }

    public function test_legal_hold_preserves_member_and_billing_snapshot(): void
    {
        $buyer = User::factory()->create();
        $order = $this->order($buyer, 'fulfilled', true);

        try {
            $buyer->delete();
            $this->fail('A legal hold was bypassed.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('users', ['id' => $buyer->id]);
            $this->assertSame('Private Buyer', $order->fresh()->billing_snapshot['name']);
        }
    }

    public function test_completed_sandbox_orders_keep_financial_facts_without_identifying_billing_data(): void
    {
        $buyer = User::factory()->create();
        BillingProfile::query()->create(['user_id' => $buyer->id, 'name' => 'Private Buyer', 'country' => 'DK']);
        $order = $this->order($buyer, 'fulfilled');
        $buyer->delete();

        $this->assertDatabaseMissing('users', ['id' => $buyer->id]);
        $this->assertDatabaseMissing('commerce_billing_profiles', ['user_id' => $buyer->id]);
        $stored = $order->fresh();
        $this->assertNull($stored->user_id);
        $this->assertSame(['anonymized' => true], $stored->billing_snapshot);
        $this->assertSame(10000, $stored->total_minor);
        $this->assertSame('DKK', $stored->currency);
        $this->assertSame($order->snapshot, $stored->snapshot);
        $this->assertSame($order->gateway_account_id, $stored->gateway_account_id);
    }

    public function test_terminal_zero_total_order_keeps_nonfinancial_facts_without_billing_identity(): void
    {
        $buyer = User::factory()->create();
        $order = Order::query()->create([
            'user_id' => $buyer->id, 'status' => 'fulfilled_without_payment', 'payment_source' => 'none',
            'billing_snapshot' => ['name' => 'Private Buyer'], 'tax_snapshot' => ['mode' => 'none'],
            'snapshot' => ['product' => ['name' => 'Access']], 'currency' => 'DKK',
            'subtotal_minor' => 1000, 'discount_minor' => 1000, 'tax_minor' => 0, 'total_minor' => 0,
            'idempotency_key' => (string) Str::uuid(), 'fulfilled_at' => now(),
        ]);

        $buyer->delete();
        $this->assertDatabaseMissing('users', ['id' => $buyer->id]);
        $this->assertNull($order->fresh()->user_id);
        $this->assertSame(['anonymized' => true], $order->fresh()->billing_snapshot);
        $this->assertSame('fulfilled_without_payment', $order->fresh()->status);
        $this->assertSame(0, $order->fresh()->total_minor);
    }

    public function test_non_commerce_member_can_still_be_deleted(): void
    {
        $buyer = User::factory()->create();
        $buyer->delete();
        $this->assertDatabaseMissing('users', ['id' => $buyer->id]);
    }
}
