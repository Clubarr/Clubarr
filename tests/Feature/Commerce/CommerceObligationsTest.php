<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Subscriptions\Subscription;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceObligationsTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => []]);
    }

    private function subscription(): Subscription
    {
        $member = User::factory()->create();
        $product = Product::query()->forceCreate(['kind' => 'subscription', 'name' => 'Monthly', 'visible' => 'members']);
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4900, 'tax_mode' => 'inclusive', 'interval' => 'month']);
        $order = Order::query()->create(['user_id' => $member->id, 'status' => 'fulfilled', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4900, 'discount_minor' => 0, 'total_minor' => 4900, 'gateway_account_id' => $this->account->id,
            'idempotency_key' => hash('sha256', 'open-subscription'), 'snapshot' => $price->load('product')->snapshot(),
            'billing_snapshot' => [], 'tax_snapshot' => [], 'paid_at' => now()]);

        return Subscription::query()->create(['user_id' => $member->id, 'order_id' => $order->id, 'price_id' => $price->id,
            'gateway_account_id' => $this->account->id, 'provider_subscription_ref' => 'fake_sub_guard', 'status' => 'active']);
    }

    public function test_commerce_and_gateway_cannot_be_disabled_while_a_subscription_can_still_charge(): void
    {
        $subscription = $this->subscription();
        $mode = app(CommerceMode::class);
        $this->assertNotEmpty($mode->obligations());
        $this->post('/admin/commerce/settings', ['commerce_enabled' => false, 'commerce_currency' => 'DKK'])->assertSessionHasErrors('commerce_enabled');
        $this->post("/admin/commerce/gateways/{$this->account->public_id}/enabled", ['enabled' => false])->assertSessionHasErrors('enabled');
        $this->assertTrue($this->account->fresh()->enabled);
        $this->assertTrue($mode->enabled());

        $other = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'Other', 'enabled' => true, 'credentials' => []]);
        $this->post("/admin/commerce/gateways/{$other->public_id}/enabled", ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertFalse($other->fresh()->enabled);

        $subscription->update(['status' => 'canceled']);
        $this->assertSame([], $mode->obligations());
        $this->post("/admin/commerce/gateways/{$this->account->public_id}/enabled", ['enabled' => false])->assertSessionHasNoErrors();
        $this->post('/admin/commerce/settings', ['commerce_enabled' => false, 'commerce_currency' => 'DKK'])->assertSessionHasNoErrors();
        $this->assertFalse($mode->enabled());
    }

    public function test_open_unmatched_provider_review_blocks_disabling_until_reviewed(): void
    {
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $this->account->id, 'kind' => 'reference',
            'scope' => 'disputes', 'status' => 'completed', 'started_at' => now(), 'finished_at' => now()]);
        $item = ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => null, 'provider_ref' => 'review-me',
            'kind' => 'dispute_check', 'finding' => 'unmatched_external', 'review_status' => 'open']);
        $this->post('/admin/commerce/settings', ['commerce_enabled' => false, 'commerce_currency' => 'DKK'])->assertSessionHasErrors('commerce_enabled');
        $this->post("/admin/commerce/gateways/{$this->account->public_id}/enabled", ['enabled' => false])->assertSessionHasErrors('enabled');
        $this->assertTrue($this->account->fresh()->enabled);

        $item->update(['review_status' => 'resolved']);
        $this->assertSame([], app(CommerceMode::class)->obligations());
    }
}
