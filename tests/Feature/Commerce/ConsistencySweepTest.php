<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionRedemption;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Support\OutboxItem;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** F10-3: local consistency checks in the reconciliation sweep (no provider calls, no ledger). */
class ConsistencySweepTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function order(string $status, ?string $paidAt = null): Order
    {
        $product = new Product(['name' => 'Pass', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 5_000, 'tax_mode' => 'inclusive']);
        $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => $status, 'paid_at' => $paidAt, 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 5_000, 'discount_minor' => 0, 'total_minor' => 5_000, 'gateway_account_id' => $this->account->id,
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'X', 'country' => 'DK'], 'tax_snapshot' => []]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 5_000, 'kind' => 'access']);

        return $order;
    }

    public function test_paid_orders_without_a_receipt_are_queued_again_once_a_seller_profile_exists(): void
    {
        $missing = $this->order('paid', now()->subHours(3)->toDateTimeString());
        $failed = $this->order('fulfilled', now()->subHours(3)->toDateTimeString());
        OutboxItem::query()->insert(['kind' => Invoices::ORDER_KIND, 'key' => Invoices::ORDER_KIND.':'.$failed->public_id, 'payload' => json_encode(['order' => $failed->public_id]),
            'status' => 'failed', 'attempts' => 10, 'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame(0, OutboxItem::query()->where('kind', Invoices::ORDER_KIND)->where('status', 'pending')->count(), 'no seller profile: nothing to retry yet');

        SellerProfile::query()->create(['legal_name' => 'Kino', 'address' => 'A', 'country' => 'DK', 'receipt_prefix' => 'R', 'active_from' => now()->subMinute()]);
        $this->travel(1)->hours(); // the check runs at most hourly
        $this->order('paid', now()->subMinutes(5)->toDateTimeString()); // too recent: the normal path still runs
        $this->artisan('clubarr:commerce-reconcile');
        $this->artisan('clubarr:commerce-outbox');
        $this->assertEqualsCanonicalizing([$missing->id, $failed->id], Invoice::query()->pluck('order_id')->all());
        $this->assertSame(['receipts_requeued' => 2], array_intersect_key(ReconciliationRun::query()->where('scope', 'consistency')->latest('id')->firstOrFail()->counts, ['receipts_requeued' => 0]));
    }

    public function test_reserved_promotion_uses_on_ended_orders_are_released(): void
    {
        $promotion = Promotion::query()->create(['name' => 'Ten', 'kind' => 'percent', 'value' => 10, 'max_redemptions' => 5]);
        $code = $promotion->codes()->create(['code' => 'TEN']);
        foreach (['expired', 'failed', 'pending'] as $status) {
            $order = $this->order($status);
            PromotionRedemption::query()->create(['promotion_id' => $promotion->id, 'code_id' => $code->id, 'user_id' => $order->user_id, 'order_id' => $order->id, 'snapshot' => [], 'status' => 'reserved']);
        }
        DB::table('commerce_promotions')->where('id', $promotion->id)->update(['redeemed_count' => 3]);

        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame(['released', 'released', 'reserved'], PromotionRedemption::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, $promotion->fresh()->redeemed_count);
    }
}
