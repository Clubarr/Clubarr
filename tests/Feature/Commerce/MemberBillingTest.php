<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderStatusView;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MemberBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '0']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
    }

    private function order(User $buyer, string $status, array $extra = []): Order
    {
        return Order::query()->create($extra + [
            'user_id' => $buyer->id, 'status' => $status, 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'tax_minor' => null, 'total_minor' => 12_500,
            'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', uniqid('', true)),
            'snapshot' => ['product' => ['name' => 'Access pass', 'kind' => 'access'], 'price' => ['public_id' => 'x']],
            'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => [], 'expires_at' => now()->addHour(),
        ]);
    }

    public function test_member_status_model_distinguishes_every_state(): void
    {
        $map = ['pending' => 'awaiting_payment', 'requires_action' => 'awaiting_payment', 'paid' => 'processing', 'partially_fulfilled' => 'processing',
            'fulfilled' => 'fulfilled', 'failed' => 'failed', 'expired' => 'expired', 'capacity_review' => 'attention', 'refunded' => 'refunded', 'disputed' => 'attention'];
        foreach ($map as $status => $state) {
            $view = OrderStatusView::for($this->order($this->member, $status));
            $this->assertSame($state, $view['state'], $status);
            $this->assertNotSame('', $view['label']);
        }
        $this->assertTrue(OrderStatusView::for($this->order($this->member, 'fulfilled'))['terminal']);
        $this->assertFalse(OrderStatusView::for($this->order($this->member, 'paid'))['terminal']);
    }

    public function test_a_failed_delivery_is_shown_as_needing_attention(): void
    {
        $order = $this->order($this->member, 'paid');
        $product = new Product(['name' => 'Access pass', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12_500, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 12_500, 'kind' => 'access', 'fulfilment_status' => 'fulfilment_failed']);
        $this->assertSame('attention', OrderStatusView::for($order->fresh())['state']);
    }

    public function test_billing_lists_only_own_orders_newest_first_even_while_the_store_is_closed(): void
    {
        $old = $this->order($this->member, 'fulfilled', ['created_at' => now()->subDay()]);
        $new = $this->order($this->member, 'paid');
        $this->order(User::factory()->create(), 'paid');

        $this->actingAs($this->member)->get('/my-billing')->assertOk()->assertInertia(fn ($page) => $page->component('MemberBilling')
            ->has('orders', 2)->where('orders.0.id', $new->public_id)->where('orders.0.status.state', 'processing')
            ->where('orders.1.id', $old->public_id)->where('orders.1.total', '125.00'));
        $this->assertNotNull(StudioLayout::for($this->member, 'billing')['urls']['billing']);
    }

    public function test_recorded_payment_history_and_export_are_member_scoped_without_provider_references(): void
    {
        SellerProfile::query()->create(['legal_name' => 'Test', 'address' => 'A', 'country' => 'DK', 'receipt_prefix' => 'H', 'active_from' => now()->subDay()]);
        $own = $this->order($this->member, 'fulfilled', ['paid_at' => now()]);
        $foreign = $this->order(User::factory()->create(), 'fulfilled', ['paid_at' => now()]);
        $receipt = app(Invoices::class)->issueReceipt($own);
        foreach ([$own, $foreign] as $order) {
            $payment = DB::table('commerce_payments')->insertGetId([
                'order_id' => $order->id, 'gateway_account_id' => $this->account->id,
                'provider_payment_ref' => 'private_capture_'.$order->id, 'status' => 'partially_refunded',
                'amount_minor' => 12500, 'currency' => 'DKK', 'raw_status' => 'succeeded',
                'last_fetched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($order->id === $own->id) {
                DB::table('commerce_refunds')->insert([
                    'payment_id' => $payment, 'invoice_id' => $receipt->id, 'idempotency_key' => hash('sha256', 'refund'),
                    'provider_refund_ref' => 'private_refund', 'amount_minor' => 2500, 'currency' => 'DKK',
                    'status' => 'succeeded', 'reason' => 'Test', 'initiated_by' => 'admin', 'confirmed_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        app(SiteSettings::class)->set(['commerce_enabled' => '0']);
        $this->actingAs($this->member)->get('/my-billing')->assertOk()->assertInertia(fn ($p) => $p
            ->where('paymentHistory.complete', false)->has('paymentHistory.payments', 1)
            ->where('paymentHistory.payments.0.order', $own->public_id)
            ->where('paymentHistory.payments.0.amount', '125.00')->where('paymentHistory.payments.0.refunded', '25.00')
            ->where('paymentHistory.payments.0.gateway', 'fake')->where('paymentHistory.payments.0.environment', 'sandbox')->missing('paymentHistory.payments.0.provider_payment_ref')
            ->has('paymentHistory.refunds', 1)->where('paymentHistory.refunds.0.gateway', 'fake')->where('paymentHistory.refunds.0.amount', '25.00'));
        $export = $this->get('/my-billing/export')->assertOk()->json();
        $this->assertCount(1, $export['payment_history']['payments']);
        $this->assertCount(1, $export['payment_history']['refunds']);
        $this->assertFalse($export['payment_history']['complete']);
        $this->assertSame('fake', $export['payment_history']['payments'][0]['gateway']);
        $this->assertStringNotContainsString('private_capture_', json_encode($export));
        $this->assertStringNotContainsString('private_refund', json_encode($export));
        $this->assertStringNotContainsString($foreign->public_id, json_encode($export));
    }

    public function test_purchases_stay_reachable_when_commerce_is_off(): void
    {
        $order = $this->order($this->member, 'fulfilled');
        app(SiteSettings::class)->set(['commerce_enabled' => '0']);
        $this->actingAs($this->member)->get('/my-billing')->assertOk();
        $this->get("/store/return/{$order->public_id}")->assertOk();

        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)->get('/my-billing')->assertNotFound();
        $this->assertNull(StudioLayout::for($other, 'home')['urls']['billing']);
    }

    public function test_status_endpoint_is_owner_only_and_settles_from_the_provider(): void
    {
        $order = $this->order($this->member, 'pending', ['checkout_ref' => null]);
        $this->actingAs(User::factory()->create())->getJson("/store/orders/{$order->public_id}/status")->assertNotFound();

        $this->actingAs($this->member)->getJson("/store/orders/{$order->public_id}/status")->assertOk()
            ->assertJson(['state' => 'awaiting_payment', 'terminal' => false])->assertHeader('Cache-Control', 'no-store, private');

        $order->forceFill(['status' => 'failed'])->save();
        $this->getJson("/store/orders/{$order->public_id}/status")->assertJson(['state' => 'failed', 'terminal' => true]);
    }
}
