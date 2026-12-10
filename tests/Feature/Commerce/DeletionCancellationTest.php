<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\FinancialDeletion;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Subscriptions\DeletionCancellations;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\OutboxItem;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** R8 (§4.17), gateway side: cancel every open subscription of a member being deleted and verify it with a fresh fetch. */
class DeletionCancellationTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function subscription(bool $activate = true): Subscription
    {
        $line = ProductLine::query()->create(['name' => 'L'.uniqid()]);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members', 'product_line_id' => $line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month', 'interval_count' => 1]);
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', uniqid('', true)),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => []]);
        [$sub] = app(SubscriptionLifecycle::class)->start($order, 'https://x/r', 'https://x/c');
        if ($activate) {
            FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
            app(SubscriptionLifecycle::class)->apply($sub->fresh());
        }

        return $sub->fresh();
    }

    public function test_every_open_subscription_is_cancelled_now_and_verified_before_deletion_may_proceed(): void
    {
        $a = $this->subscription();
        $b = $this->subscription();
        $cancellations = app(DeletionCancellations::class);
        $this->assertTrue($cancellations->settled(User::factory()->create()), 'nothing to cancel');
        $this->assertSame(2, $cancellations->request($this->member));
        $this->assertSame(2, $cancellations->request($this->member) + 2, 'queued once per subscription');
        $this->assertFalse($cancellations->settled($this->member), 'held until verified');

        $this->artisan('clubarr:commerce-outbox');
        $this->assertSame(['canceled', 'canceled'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertTrue($cancellations->settled($this->member));
    }

    public function test_an_unverifiable_cancellation_is_retried_and_then_becomes_a_deletion_review_case(): void
    {
        $sub = $this->subscription();
        Cache::forget('commerce:fake:sub:'.$sub->provider_subscription_ref); // the provider no longer answers for it
        app(DeletionCancellations::class)->request($this->member);

        for ($i = 0; $i < 12; $i++) {
            $this->artisan('clubarr:commerce-outbox');
            $this->travel(2)->hours();
        }
        $this->assertSame('failed', OutboxItem::query()->where('kind', DeletionCancellations::KIND)->sole()->status);
        $this->assertFalse(app(DeletionCancellations::class)->settled($this->member));

        $this->artisan('clubarr:commerce-reconcile');
        $this->artisan('clubarr:commerce-reconcile');
        $item = ReconciliationItem::query()->where('kind', 'deletion_cancel')->sole();
        $this->assertSame(['open', $sub->public_id, $sub->provider_subscription_ref], [$item->review_status, $item->details['subscription'], $item->details['provider_subscription']]);
    }

    public function test_open_subscription_blocks_deletion_even_when_its_order_is_terminal(): void
    {
        $subscription = $this->subscription();
        Order::query()->whereKey($subscription->order_id)->update(['status' => 'fulfilled']);

        $this->assertNotNull(FinancialDeletion::reason($this->member));
        try {
            $this->member->delete();
            $this->fail('A member with an open subscription was deleted.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('users', ['id' => $this->member->id]);
            $this->assertSame('active', $subscription->fresh()->status);
            $this->assertSame($this->member->id, $subscription->fresh()->user_id);
        }
    }

    public function test_terminal_subscription_does_not_add_a_deletion_blocker(): void
    {
        $subscription = $this->subscription();
        Order::query()->whereKey($subscription->order_id)->update(['status' => 'fulfilled']);
        Subscription::query()->whereKey($subscription->id)->update(['status' => 'expired']);

        $this->assertNull(FinancialDeletion::reason($this->member));
    }

    public function test_finished_subscriptions_need_nothing(): void
    {
        $sub = $this->subscription();
        Subscription::query()->whereKey($sub->id)->update(['status' => 'expired']);
        $this->assertSame(0, app(DeletionCancellations::class)->request($this->member));
        $this->assertTrue(app(DeletionCancellations::class)->settled($this->member));
    }
}
