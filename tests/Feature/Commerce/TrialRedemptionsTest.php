<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\TrialRedemptions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class TrialRedemptionsTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $buyer, ProductLine $line, int $days = 7): Order
    {
        $gateway = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'Test account']);

        return Order::query()->create([
            'user_id' => $buyer->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'billing_snapshot' => ['country' => 'DK'], 'tax_snapshot' => ['mode' => 'none'],
            'snapshot' => ['product' => ['kind' => 'subscription', 'product_line_id' => $line->id], 'price' => ['trial_days' => $days]],
            'currency' => 'DKK', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000,
            'gateway_account_id' => $gateway->id, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_verified_trial_record_is_idempotent_and_blocks_a_second_trial_on_the_line(): void
    {
        $buyer = User::factory()->create();
        $line = ProductLine::query()->create(['name' => 'Premium']);
        $order = $this->order($buyer, $line);
        $trials = app(TrialRedemptions::class);
        $this->assertTrue($trials->available($buyer, $line->id));
        $trials->recordVerifiedTrial($order);
        $trials->recordVerifiedTrial($order);
        $this->assertDatabaseCount('commerce_trial_redemptions', 1);
        $this->assertFalse($trials->available($buyer, $line->id));
        $this->assertTrue($trials->available(User::factory()->create(), $line->id));
        $this->assertTrue($trials->available($buyer, ProductLine::query()->create(['name' => 'Basic'])->id));
        $this->expectException(InvalidArgumentException::class);
        $trials->recordVerifiedTrial($this->order($buyer, $line));
    }

    public function test_a_price_without_a_trial_cannot_redeem_one(): void
    {
        $order = $this->order(User::factory()->create(), ProductLine::query()->create(['name' => 'Premium']), 0);
        $this->expectException(InvalidArgumentException::class);
        app(TrialRedemptions::class)->recordVerifiedTrial($order);
    }
}
