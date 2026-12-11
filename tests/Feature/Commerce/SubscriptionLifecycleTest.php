<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\SubscriptionEvents;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\OutboxItem;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** F5-2: provider-managed subscriptions through the gateway contract; state only from fresh fetches. */
class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members', 'product_line_id' => $line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month', 'trial_days' => 0]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x', 'merchant_ref' => 'fake-merchant']);
        $this->order = Order::query()->create(['user_id' => $member->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', 'o'),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
    }

    private function events(string $kind): array
    {
        return OutboxItem::query()->where('kind', $kind)->orderBy('id')->pluck('payload')->all();
    }

    public function test_start_creates_a_pending_subscription_and_a_provider_approval(): void
    {
        [$sub, $start] = app(SubscriptionLifecycle::class)->start($this->order, 'https://club.test/return', 'https://club.test/cancel');
        $this->assertSame(['pending', null, $this->order->id], [$sub->status, $sub->active_slot, $sub->order_id]);
        $this->assertStringStartsWith('fake_sub_', (string) $sub->provider_subscription_ref);
        $this->assertStringContainsString('fake_ref=', $start->redirectUrl);
        [$again] = app(SubscriptionLifecycle::class)->start($this->order, 'https://club.test/return', 'https://club.test/cancel');
        $this->assertTrue($again->is($sub), 'idempotent per order');
    }

    public function test_a_verified_first_payment_activates_and_publishes_the_period_once(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        $lifecycle = app(SubscriptionLifecycle::class);
        $lifecycle->apply($sub);
        $this->assertSame('pending', $sub->fresh()->status);
        $this->assertSame([], $this->events(SubscriptionEvents::PERIOD_PAID));

        FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
        $lifecycle->apply($sub->fresh());
        $lifecycle->apply($sub->fresh());
        $fresh = $sub->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertNotNull($fresh->current_period_end);
        $periods = $this->events(SubscriptionEvents::PERIOD_PAID);
        $this->assertCount(1, $periods);
        $this->assertSame([$sub->public_id, 4_900, 'DKK', false], [$periods[0]['subscription'], $periods[0]['amount_minor'], $periods[0]['currency'], $periods[0]['trial']]);
        $this->assertSame('active', $this->events(SubscriptionEvents::STATUS_CHANGED)[0]['status']);
        $this->assertDatabaseCount('commerce_payments', 1);
        $this->assertDatabaseHas('commerce_payments', [
            'id' => $fresh->last_payment_id, 'order_id' => $this->order->id,
            'subscription_id' => $sub->id, 'gateway_account_id' => $this->account->id,
            'provider_payment_ref' => $periods[0]['payment_ref'], 'status' => 'succeeded',
            'amount_minor' => 4900, 'currency' => 'DKK', 'fee_minor' => null,
        ]);
    }

    public function test_renewal_publishes_the_next_period_and_failure_goes_past_due_without_a_period(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        $ref = (string) $sub->provider_subscription_ref;
        FakeGateway::activateSubscription($ref);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());

        FakeGateway::renewSubscription($ref, paid: true);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertCount(2, $this->events(SubscriptionEvents::PERIOD_PAID));

        FakeGateway::renewSubscription($ref, paid: false);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertSame('past_due', $sub->fresh()->status);
        $this->assertCount(2, $this->events(SubscriptionEvents::PERIOD_PAID), 'an unpaid renewal never publishes a period');
        $this->assertDatabaseCount('commerce_payments', 2);
        $this->assertSame($this->events(SubscriptionEvents::PERIOD_PAID)[1]['payment_ref'], DB::table('commerce_payments')->where('id', $sub->fresh()->last_payment_id)->value('provider_payment_ref'));
    }

    public function test_cancel_at_period_end_keeps_the_subscription_active(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());

        app(SubscriptionLifecycle::class)->cancel($sub->fresh(), atPeriodEnd: true);
        $fresh = $sub->fresh();
        $this->assertSame(['active', true], [$fresh->status, $fresh->cancel_at_period_end]);
        $last = collect($this->events(SubscriptionEvents::STATUS_CHANGED))->last();
        $this->assertSame(['active', true], [$last['status'], $last['cancel_at_period_end']]);
    }

    public function test_a_provider_reference_for_another_order_never_changes_the_subscription(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        FakeGateway::activateSubscription((string) $sub->provider_subscription_ref, orderReference: '01JOTHERORDER0000000000000');
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertSame('pending', $sub->fresh()->status);
        $this->assertSame([], $this->events(SubscriptionEvents::PERIOD_PAID));
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.subscription.mismatch')->exists());
        $this->assertDatabaseCount('commerce_payments', 0);
    }

    public function test_a_period_paid_below_the_order_total_is_audited_and_never_published(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        $ref = (string) $sub->provider_subscription_ref;
        $key = 'commerce:fake:sub:'.$ref;
        cache()->put($key, ['amount' => 100] + cache()->get($key), 3600); // the provider charges less than asked
        FakeGateway::activateSubscription($ref);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());

        $this->assertSame([], $this->events(SubscriptionEvents::PERIOD_PAID));
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.subscription.payment_mismatch')->exists());
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertNull($sub->fresh()->last_payment_id);
    }

    public function test_an_older_provider_observation_never_rewinds_the_subscription_or_paid_period(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        $ref = (string) $sub->provider_subscription_ref;
        $key = 'commerce:fake:sub:'.$ref;
        FakeGateway::activateSubscription($ref);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $old = cache()->get($key);
        FakeGateway::renewSubscription($ref, true);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $new = $sub->fresh();
        $version = $new->status_version;
        $end = $new->current_period_end;
        $paymentId = $new->last_payment_id;
        cache()->put($key, ['status' => 'past_due'] + $old, 3600);

        app(SubscriptionLifecycle::class)->apply($new);
        $fresh = $sub->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertTrue($fresh->current_period_end->eq($end));
        $this->assertSame($version, $fresh->status_version);
        $this->assertSame($paymentId, $fresh->last_payment_id);
        $this->assertCount(2, $this->events(SubscriptionEvents::PERIOD_PAID));
        $this->assertDatabaseCount('commerce_payments', 2);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.subscription.stale_observation')->exists());
    }
}
