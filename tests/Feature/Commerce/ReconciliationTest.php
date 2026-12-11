<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Support\Money;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F10 per-reference reconciliation (revision 4 §4.10, §8.1): fresh provider fetches; differences go to review, never auto-change. */
class ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x', 'merchant_ref' => 'fake-merchant']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function order(string $status, \DateTimeInterface $created): Order
    {
        $buyer = User::factory()->create(['email_verified_at' => now()]);
        $order = Order::query()->create(['user_id' => $buyer->id, 'status' => $status, 'paid_at' => $status === 'pending' ? null : $created, 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'total_minor' => 12_500, 'gateway_account_id' => $this->account->id,
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => ['product' => ['name' => 'Pass']], 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'],
            'tax_snapshot' => [], 'expires_at' => now()->addHours(2)]);
        Order::query()->whereKey($order->id)->update(['created_at' => $created, 'updated_at' => $created]);
        $start = app(FakeGateway::class)->createCheckout($this->account, new CheckoutRequest($order->public_id, Money::of(12_500, 'DKK'), 'Pass', 'https://x/r', 'https://x/c', 'k'.$order->id));
        Order::query()->whereKey($order->id)->update(['checkout_ref' => $start->providerRef]);

        return $order->fresh();
    }

    public function test_a_pending_order_paid_at_the_provider_is_settled_by_the_sweep(): void
    {
        $order = $this->order('pending', now()->subMinutes(15));
        FakeGateway::complete($order->checkout_ref, 'succeeded');
        $this->artisan('clubarr:commerce-reconcile')->assertSuccessful();

        $this->assertSame('paid', $order->fresh()->status);
        $run = ReconciliationRun::query()->firstOrFail();
        $this->assertSame(['reference', 'completed', 1], [$run->kind, $run->status, $run->counts['checked']]);
        $this->assertSame('matched', ReconciliationItem::query()->value('finding'));
    }

    public function test_recently_created_pending_orders_wait_for_the_first_recheck(): void
    {
        $order = $this->order('pending', now()->subMinutes(3));
        FakeGateway::complete($order->checkout_ref, 'succeeded');
        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame('pending', $order->fresh()->status, 'first re-fetch at 10 minutes');
    }

    public function test_a_paid_order_refunded_at_the_provider_goes_to_review_unchanged(): void
    {
        $order = $this->order('paid', now()->subDays(3));
        FakeGateway::complete($order->checkout_ref, 'refunded');
        $this->artisan('clubarr:commerce-reconcile');

        $this->assertSame('paid', $order->fresh()->status, 'never changed automatically');
        $item = ReconciliationItem::query()->firstOrFail();
        $this->assertSame(['mismatch', 'open', $order->checkout_ref], [$item->finding, $item->review_status, $item->provider_ref]);
        $this->assertStringContainsString('refunded', (string) $item->details['provider_status']);

        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame(1, ReconciliationItem::query()->where('review_status', 'open')->count(), 'one open case per difference');
    }

    public function test_old_paid_orders_are_outside_the_35_day_window(): void
    {
        $order = $this->order('paid', now()->subDays(40));
        FakeGateway::complete($order->checkout_ref, 'refunded');
        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame(0, ReconciliationItem::query()->count());
    }

    public function test_review_queue_is_readable_with_view_and_resolved_with_reauthentication(): void
    {
        $order = $this->order('paid', now()->subDays(1));
        FakeGateway::complete($order->checkout_ref, 'refunded');
        $this->artisan('clubarr:commerce-reconcile');
        $item = ReconciliationItem::query()->firstOrFail();

        StaffRole::query()->forceCreate(['key' => 'viewer', 'name' => 'V', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $viewer = User::factory()->create(['is_admin' => true, 'admin_role' => 'viewer']);
        $this->actingAs($viewer)->get('/admin/commerce/reconciliation')->assertOk()
            ->assertInertia(fn ($p) => $p->component('CommerceReconciliation')->where('items.0.id', $item->id)->where('items.0.order', $order->public_id));
        $this->post("/admin/commerce/reconciliation/{$item->id}/resolve", ['status' => 'resolved', 'note' => 'Refunded in the dashboard'])->assertForbidden();

        $this->actingAs($this->admin)->post("/admin/commerce/reconciliation/{$item->id}/resolve", ['status' => 'resolved', 'note' => 'x'])->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post("/admin/commerce/reconciliation/{$item->id}/resolve", ['status' => 'resolved', 'note' => 'Refunded in the dashboard'])->assertSessionHasNoErrors();
        $this->assertSame(['resolved', $this->admin->id], [$item->fresh()->review_status, $item->fresh()->resolved_by]);
    }

    public function test_late_capture_without_webhook_is_recovered_once_and_cannot_be_dismissed(): void
    {
        $order = $this->order('expired', now()->subMinutes(20));
        FakeGateway::complete($order->checkout_ref, 'succeeded');
        $this->artisan('clubarr:commerce-reconcile')->assertSuccessful();

        $this->assertSame('expired', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'amount_minor' => 12500]);
        $this->assertDatabaseCount('member_entitlements', 0);
        $item = ReconciliationItem::query()->where('kind', 'late_capture')->sole();
        $this->assertSame('open', $item->review_status);

        $this->travel(1)->days();
        $this->artisan('clubarr:commerce-reconcile')->assertSuccessful();
        $this->assertSame(1, ReconciliationItem::query()->where('kind', 'late_capture')->count());
        $this->assertDatabaseCount('commerce_payments', 1);

        $this->actingAs($this->admin)->get('/admin/commerce/reconciliation')->assertOk()
            ->assertInertia(fn ($p) => $p->where('items.0.kind', 'late_capture')->where('items.0.resolvable', false));
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post("/admin/commerce/reconciliation/{$item->id}/resolve", ['status' => 'ignored', 'note' => 'Ignore'])->assertForbidden();
        $this->assertSame('open', $item->fresh()->review_status);
    }
}
