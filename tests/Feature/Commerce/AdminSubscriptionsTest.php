<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F5-6: admin subscription list, details, refresh and cancel, behind permissions, audit and reauthentication. */
class AdminSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GatewayAccount $account;

    private ProductLine $line;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->line = ProductLine::query()->create(['name' => 'Plans']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function subscription(string $name, string $memberName = 'Anna Berg'): Subscription
    {
        $member = User::factory()->create(['name' => $memberName, 'email' => strtolower(str_replace(' ', '.', $memberName)).'@example.com', 'email_verified_at' => now()]);
        $product = new Product(['name' => $name, 'visible' => 'members', 'product_line_id' => $this->line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month', 'interval_count' => 1]);
        $order = Order::query()->create(['user_id' => $member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', uniqid('', true)),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => []]);
        [$sub] = app(SubscriptionLifecycle::class)->start($order, 'https://x/r', 'https://x/c');
        FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());

        return $sub->fresh();
    }

    private function viewer(): User
    {
        StaffRole::query()->forceCreate(['key' => 'viewer', 'name' => 'V', 'permissions' => [Permission::COMMERCE_VIEW]]);

        return User::factory()->create(['is_admin' => true, 'admin_role' => 'viewer']);
    }

    public function test_the_list_is_masked_searchable_and_filterable(): void
    {
        $gold = $this->subscription('Gold');
        $silver = $this->subscription('Silver', 'Bo Lund');
        Subscription::query()->whereKey($silver->id)->update(['status' => 'past_due']);

        $this->actingAs($this->viewer())->get('/admin/commerce/subscriptions')->assertOk()->assertInertia(fn ($p) => $p->component('CommerceSubscriptions')
            ->has('subscriptions.data', 2)->where('subscriptions.data.1.member', 'A. B. · @example.com')->where('canManage', false));
        $this->get('/admin/commerce/subscriptions?status=past_due')->assertInertia(fn ($p) => $p->has('subscriptions.data', 1)->where('subscriptions.data.0.id', $silver->public_id));
        $this->get('/admin/commerce/subscriptions?q=gold')->assertInertia(fn ($p) => $p->has('subscriptions.data', 1)->where('subscriptions.data.0.id', $gold->public_id));
        $this->get('/admin/commerce/subscriptions?q='.substr($silver->public_id, -8))->assertInertia(fn ($p) => $p->has('subscriptions.data', 1));
        $this->get('/admin/commerce/subscriptions?status=bogus')->assertSessionHasErrors('status');
    }

    public function test_details_show_provider_state_history_and_review_items(): void
    {
        $sub = $this->subscription('Gold');
        $sub->forceFill(['cancel_reason' => 'too_expensive', 'cancel_comment' => 'secret words'])->save();
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $this->account->id, 'kind' => 'reference', 'scope' => 'payments', 'status' => 'completed', 'started_at' => now()]);
        ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => $sub->order_id, 'provider_ref' => 'x', 'kind' => 'payment_check', 'finding' => 'mismatch', 'review_status' => 'open']);

        $this->actingAs($this->viewer())->get("/admin/commerce/subscriptions/{$sub->public_id}")->assertOk()->assertInertia(fn ($p) => $p->component('CommerceSubscription')
            ->where('subscription.id', $sub->public_id)->where('subscription.providerRef', $sub->provider_subscription_ref)
            ->where('subscription.cancelReason', 'Too expensive')->missing('subscription.cancelComment')
            ->has('reviewItems', 1)->has('history'));
        $this->actingAs($this->admin)->get("/admin/commerce/subscriptions/{$sub->public_id}")
            ->assertInertia(fn ($p) => $p->where('subscription.cancelComment', null)->where('canManage', true)); // free text needs commerce.sensitive_data + reauth
    }

    public function test_cancel_needs_the_permission_reauthentication_and_is_audited(): void
    {
        $sub = $this->subscription('Gold');
        $this->actingAs($this->viewer())->post("/admin/commerce/subscriptions/{$sub->public_id}/cancel", ['when' => 'period_end'])->assertForbidden();

        $this->actingAs($this->admin)->post("/admin/commerce/subscriptions/{$sub->public_id}/cancel", ['when' => 'period_end'])->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post("/admin/commerce/subscriptions/{$sub->public_id}/cancel", ['when' => 'period_end', 'note' => 'Asked by phone'])->assertSessionHasNoErrors();
        $this->assertSame(['active', true], [$sub->fresh()->status, $sub->fresh()->cancel_at_period_end]);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.subscription.admin_cancel')->where('actor_id', $this->admin->id)->exists());

        $this->post("/admin/commerce/subscriptions/{$sub->public_id}/cancel", ['when' => 'now', 'note' => 'Fraud'])->assertSessionHasNoErrors();
        $this->assertSame('canceled', $sub->fresh()->status);
        $this->post("/admin/commerce/subscriptions/{$sub->public_id}/cancel", ['when' => 'now'])->assertSessionHasErrors('subscription');
    }

    public function test_refresh_reapplies_the_provider_state(): void
    {
        $sub = $this->subscription('Gold');
        Subscription::query()->whereKey($sub->id)->update(['status' => 'suspended']);
        $this->actingAs($this->viewer())->post("/admin/commerce/subscriptions/{$sub->public_id}/refresh")->assertForbidden();
        $this->actingAs($this->admin)->post("/admin/commerce/subscriptions/{$sub->public_id}/refresh")->assertSessionHasNoErrors();
        $this->assertSame('active', $sub->fresh()->status);
    }

    public function test_cancel_reasons_are_configurable_with_reauthentication(): void
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/subscriptions/reasons', ['reasons' => "Price\nMoving abroad"])->assertSessionHasNoErrors();
        $this->get('/admin/commerce/subscriptions')->assertInertia(fn ($p) => $p->where('cancelReasons', "Price\nMoving abroad"));
        $this->actingAs($this->viewer())->post('/admin/commerce/subscriptions/reasons', ['reasons' => 'x'])->assertForbidden();
    }
}
