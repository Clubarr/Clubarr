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
use App\Commerce\Subscriptions\SubscriptionEvents;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\OutboxItem;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F10: subscriptions are re-fetched when a webhook may have been missed; what stays inconsistent goes to review. */
class SubscriptionSweepTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function subscription(): Subscription
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members', 'product_line_id' => $line->id, 'rank' => 1]);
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

    public function test_a_missed_renewal_webhook_is_caught_by_the_sweep(): void
    {
        $sub = $this->subscription();
        $this->travelTo($sub->current_period_end->copy()->addHours(2));
        FakeGateway::renewSubscription((string) $sub->provider_subscription_ref, true); // the provider renewed; no webhook arrived

        $this->artisan('clubarr:commerce-reconcile');
        $this->assertTrue($sub->fresh()->current_period_end->isFuture());
        $this->assertSame(2, OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->count());
        $this->assertSame(1, ReconciliationRun::query()->where('scope', 'subscription')->count());
        $this->assertSame(0, ReconciliationItem::query()->where('review_status', 'open')->count());
    }

    public function test_a_period_that_stays_lapsed_while_the_provider_says_active_goes_to_review_once(): void
    {
        $sub = $this->subscription();
        $this->travelTo($sub->current_period_end->copy()->addDays(2)); // the provider never renewed nor ended it

        $this->artisan('clubarr:commerce-reconcile');
        $this->travel(1)->hours();
        $this->artisan('clubarr:commerce-reconcile');
        $item = ReconciliationItem::query()->where('kind', 'subscription_check')->sole();
        $this->assertSame(['mismatch', 'open', $sub->order_id], [$item->finding, $item->review_status, $item->order_id]);
        $this->assertSame($sub->public_id, $item->details['subscription']);
    }

    public function test_healthy_subscriptions_are_not_fetched(): void
    {
        $sub = $this->subscription();
        $version = $sub->status_version;
        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame($version, $sub->fresh()->status_version);
        $this->assertSame(0, ReconciliationRun::query()->where('scope', 'subscription')->value('counts')['checked'] ?? 0);
    }
}
