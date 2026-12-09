<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class CapacityReservationsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_capacity' => true]);
        $this->product = Product::query()->forceCreate(['kind' => 'credits', 'name' => 'Limited pack', 'credits' => 5]);
    }

    private function item(int $quantity = 1): OrderItem
    {
        $price = $this->product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1000, 'tax_mode' => 'none']);
        $account = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'Test account']);
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'billing_snapshot' => ['country' => 'DK'], 'tax_snapshot' => ['mode' => 'none'], 'snapshot' => $price->snapshot(),
            'currency' => 'DKK', 'subtotal_minor' => 1000 * $quantity, 'discount_minor' => 0, 'tax_minor' => 0,
            'total_minor' => 1000 * $quantity, 'gateway_account_id' => $account->id, 'idempotency_key' => (string) Str::uuid(),
        ]);

        return $order->items()->create(['product_id' => $this->product->id, 'price_id' => $price->id,
            'quantity' => $quantity, 'unit_minor' => 1000, 'kind' => 'credits']);
    }

    private function counts(int $used, int $reserved): void
    {
        $this->assertDatabaseHas('commerce_capacity', ['product_id' => $this->product->id, 'used' => $used, 'reserved' => $reserved]);
    }

    public function test_unlimited_product_has_no_reservation_and_flag_is_off_by_default_for_configuration(): void
    {
        config(['clubarr.commerce_capacity' => false]);
        $service = app(CapacityReservations::class);
        $item = $this->item();
        $this->assertTrue($service->reserve($item, now()->addHour()));
        $this->assertTrue($service->convert($item));
        $this->assertDatabaseCount('commerce_capacity_reservations', 0);
        $this->expectException(InvalidArgumentException::class);
        $service->setLimit($this->product, 2);
    }

    public function test_reserving_and_converting_is_idempotent_and_cannot_oversell(): void
    {
        $service = app(CapacityReservations::class);
        $service->setLimit($this->product, 3);
        $first = $this->item(2);
        $second = $this->item(2);
        $this->assertTrue($service->reserve($first, now()->addHour()));
        $this->assertTrue($service->reserve($first, now()->addHour()));
        $this->assertFalse($service->reserve($second, now()->addHour()));
        $this->counts(0, 2);
        $this->assertTrue($service->convert($first));
        $this->assertTrue($service->convert($first));
        $this->assertFalse($service->convert($second));
        $this->counts(2, 0);
    }

    public function test_expiry_releases_capacity_and_late_settlement_must_recheck_availability(): void
    {
        $service = app(CapacityReservations::class);
        $service->setLimit($this->product, 1);
        $first = $this->item();
        $second = $this->item();
        $this->assertTrue($service->reserve($first, now()->addMinute()));
        $this->assertFalse($service->expire($first));
        $this->travel(2)->minutes();
        $this->assertTrue($service->expire($first));
        $this->assertFalse($service->expire($first));
        $this->counts(0, 0);
        $this->assertTrue($service->reserve($second, now()->addHour()));
        $this->assertFalse($service->convert($first));
        $this->assertTrue($service->release($second));
        $this->assertTrue($service->convert($first));
        $this->counts(1, 0);
        $this->assertDatabaseHas('commerce_capacity_reservations', ['order_item_id' => $first->id, 'status' => 'converted']);
    }

    public function test_disabling_flag_cannot_bypass_an_existing_capacity_limit(): void
    {
        $service = app(CapacityReservations::class);
        $service->setLimit($this->product, 1);
        $this->assertTrue($service->reserve($this->item(), now()->addHour()));
        config(['clubarr.commerce_capacity' => false]);
        $this->assertFalse($service->reserve($this->item(), now()->addHour()));
        $this->counts(0, 1);
    }

    public function test_limit_cannot_be_reduced_below_committed_or_reserved_units(): void
    {
        $service = app(CapacityReservations::class);
        $service->setLimit($this->product, 3);
        $item = $this->item(2);
        $service->reserve($item, now()->addHour());
        $this->expectException(InvalidArgumentException::class);
        $service->setLimit($this->product, 1);
    }

    public function test_capacity_conversion_rolls_back_with_outer_fulfilment_transaction(): void
    {
        $service = app(CapacityReservations::class);
        $service->setLimit($this->product, 2);
        $item = $this->item();
        $service->reserve($item, now()->addHour());
        DB::beginTransaction();
        try {
            $this->assertTrue($service->convert($item));
            $this->counts(1, 0);
        } finally {
            DB::rollBack();
        }
        $this->counts(0, 1);
        $this->assertDatabaseHas('commerce_capacity_reservations', ['order_item_id' => $item->id, 'status' => 'reserved']);
    }

    public function test_expiry_command_releases_only_due_reservations(): void
    {
        $service = app(CapacityReservations::class);
        $service->setLimit($this->product, 3);
        $due = $this->item();
        $later = $this->item();
        $converted = $this->item();
        $service->reserve($due, now()->addMinute());
        $service->reserve($later, now()->addHour());
        $service->reserve($converted, now()->addMinute());
        $service->convert($converted);
        $this->travel(2)->minutes();

        $this->artisan('clubarr:commerce-expire-capacity')->assertSuccessful();
        $this->counts(1, 1);
        $this->assertDatabaseHas('commerce_capacity_reservations', ['order_item_id' => $due->id, 'status' => 'expired']);
        $this->assertDatabaseHas('commerce_capacity_reservations', ['order_item_id' => $later->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('commerce_capacity_reservations', ['order_item_id' => $converted->id, 'status' => 'converted']);
    }
}
