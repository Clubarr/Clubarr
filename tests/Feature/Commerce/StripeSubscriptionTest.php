<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionEvents;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\OutboxItem;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\ApiRequestor;
use Tests\TestCase;

/** F5-3: Stripe Subscriptions in test mode through Checkout (mode subscription); state from fresh fetches. */
class StripeSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_testsecretvalue1234567890';

    private FakeStripeApi $api;

    private Order $order;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStripeApi;
        ApiRequestor::setHttpClient($this->api);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members', 'product_line_id' => $line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month', 'interval_count' => 1, 'trial_days' => 7]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'webhook_secret' => self::SECRET, 'merchant_ref' => 'acct_test_123']);
        $this->order = Order::query()->create(['user_id' => $member->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', 'o'),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
        $this->api->subscription = ['metadata' => ['order' => $this->order->public_id]];
        $this->api->session = ['mode' => 'subscription', 'subscription' => null, 'client_reference_id' => $this->order->public_id];
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function test_start_opens_a_subscription_checkout_with_the_server_price_and_trial(): void
    {
        [$sub, $start] = app(SubscriptionLifecycle::class)->start($this->order, 'https://club.test/return', 'https://club.test/cancel');
        $sent = $this->api->last();
        $this->assertSame('POST /v1/checkout/sessions', $sent['call']);
        $item = $sent['params']['line_items'][0]['price_data'];
        $this->assertSame(['subscription', 4_900, 'dkk', 'month', 1, 7, $this->order->public_id], [$sent['params']['mode'], $item['unit_amount'], $item['currency'],
            $item['recurring']['interval'], $item['recurring']['interval_count'], $sent['params']['subscription_data']['trial_period_days'], $sent['params']['subscription_data']['metadata']['order']]);
        $this->assertSame(['cs_test_1', 'pending'], [$sub->provider_subscription_ref, $sub->status]);
        $this->assertStringStartsWith('https://checkout.stripe.com/', $start->redirectUrl);
    }

    public function test_the_session_reference_becomes_the_subscription_and_a_paid_invoice_publishes_the_period(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertSame(['pending', 'cs_test_1'], [$sub->fresh()->status, $sub->fresh()->provider_subscription_ref], 'not completed yet');

        $this->api->session = ['subscription' => 'sub_test_1'] + $this->api->session;
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $fresh = $sub->fresh();
        $this->assertSame(['active', 'sub_test_1'], [$fresh->status, $fresh->provider_subscription_ref]);
        $this->assertSame(1_780_000_000 + 2_592_000, $fresh->current_period_end->getTimestamp());
        $period = OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->firstOrFail()->payload;
        $this->assertSame(['in_test_1', 4_900, 'DKK', false], [$period['payment_ref'], $period['amount_minor'], $period['currency'], $period['trial']]);
    }

    public function test_statuses_are_normalised_and_an_unpaid_invoice_publishes_no_period(): void
    {
        $sub = Subscription::query()->create(['user_id' => $this->order->user_id, 'order_id' => $this->order->id, 'price_id' => $this->order->snapshot ? Price::query()->value('id') : null,
            'gateway_account_id' => $this->account->id, 'provider_subscription_ref' => 'sub_test_1', 'status' => 'active']);
        foreach (['past_due' => 'past_due', 'unpaid' => 'suspended', 'incomplete' => 'pending', 'incomplete_expired' => 'expired', 'paused' => 'suspended', 'trialing' => 'trialing'] as $stripe => $ours) {
            $this->api->subscription = ['status' => $stripe, 'latest_invoice' => ['id' => 'in_x', 'object' => 'invoice', 'status' => 'open', 'amount_paid' => 0, 'currency' => 'dkk',
                'lines' => ['object' => 'list', 'data' => [['object' => 'line_item', 'period' => ['start' => 1_780_000_000, 'end' => 1_782_592_000]]]]]] + $this->api->subscription;
            app(SubscriptionLifecycle::class)->apply($sub->fresh());
            $this->assertSame($ours, $sub->fresh()->status, $stripe);
        }
        $this->assertSame(0, OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->count());
    }

    public function test_cancel_at_period_end_and_live_mode_refusal(): void
    {
        $sub = Subscription::query()->create(['user_id' => $this->order->user_id, 'order_id' => $this->order->id, 'price_id' => Price::query()->value('id'),
            'gateway_account_id' => $this->account->id, 'provider_subscription_ref' => 'sub_test_1', 'status' => 'active']);
        app(SubscriptionLifecycle::class)->cancel($sub, atPeriodEnd: true);
        $this->assertSame('POST /v1/subscriptions/sub_test_1', collect($this->api->calls())->first(fn ($c) => str_starts_with($c, 'POST /v1/subscriptions')));
        $this->assertSame(['active', true], [$sub->fresh()->status, $sub->fresh()->cancel_at_period_end]);

        $this->api->subscription = ['livemode' => true] + $this->api->subscription;
        $before = $sub->fresh()->status_version;
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertSame($before, $sub->fresh()->status_version, 'a live-mode object never changes a sandbox subscription');
    }

    public function test_subscription_webhooks_apply_the_fresh_state(): void
    {
        $sub = Subscription::query()->create(['user_id' => $this->order->user_id, 'order_id' => $this->order->id, 'price_id' => Price::query()->value('id'),
            'gateway_account_id' => $this->account->id, 'provider_subscription_ref' => 'sub_test_1', 'status' => 'pending']);
        $body = json_encode(['id' => 'evt_s1', 'object' => 'event', 'type' => 'customer.subscription.updated', 'livemode' => false,
            'data' => ['object' => ['id' => 'sub_test_1', 'object' => 'subscription', 'status' => 'canceled']]]);
        $t = now()->getTimestamp();
        $this->call('POST', "/api/commerce/webhooks/stripe/{$this->account->public_id}", [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, self::SECRET)], $body)->assertOk();
        $this->assertSame('active', $sub->fresh()->status, 'the payload said canceled, the fresh fetch says active');
    }
}
