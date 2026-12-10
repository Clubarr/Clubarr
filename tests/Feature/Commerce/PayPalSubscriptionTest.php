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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** F5-4: PayPal Subscriptions v1 (sandbox) through the Http client; state from fresh fetches. */
class PayPalSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private GatewayAccount $account;

    private array $remote = ['status' => 'APPROVAL_PENDING'];

    private int $created = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $member = User::factory()->create(['email_verified_at' => now()]);
        $line = ProductLine::query()->create(['name' => 'Plans']);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members', 'product_line_id' => $line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month', 'interval_count' => 3]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'P', 'enabled' => true,
            'credentials' => ['client_id' => 'AbCdEf123456_client', 'client_secret' => 'EFgh789_secret_value', 'webhook_id' => '8PT597110X687430LKGECATA'], 'webhook_secret' => null]);
        $this->order = Order::query()->create(['user_id' => $member->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', 'o'),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                ! str_starts_with($r->url(), 'https://api-m.sandbox.paypal.com') => Http::response([], 500),
                $path === '/v1/oauth2/token' => Http::response(['access_token' => 'A21', 'expires_in' => 32400]),
                $path === '/v1/catalogs/products' => Http::response(['id' => 'PROD-1'], 201),
                $path === '/v1/billing/plans' => Http::response(['id' => 'P-PLAN1', 'status' => 'ACTIVE'], 201),
                $path === '/v1/billing/subscriptions' => Http::response(['id' => 'I-SUB'.(++$this->created), 'status' => 'APPROVAL_PENDING',
                    'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/webapps/billing/subscriptions?ba_token=BA-1']]], 201),
                $path === '/v1/billing/subscriptions/I-SUB1/cancel' => $this->cancelled(),
                $path === '/v1/billing/subscriptions/I-SUB1' => Http::response($this->remote + ['id' => 'I-SUB1', 'custom_id' => $this->order->public_id, 'plan_id' => 'P-PLAN1']),
                default => Http::response(['name' => 'NOT_FAKED', 'path' => $path], 404),
            };
        });
    }

    private function cancelled()
    {
        $this->remote['status'] = 'CANCELLED';

        return Http::response(null, 204);
    }

    private function paid(string $time, string $next, string $value = '49.00'): array
    {
        return ['status' => 'ACTIVE', 'billing_info' => ['last_payment' => ['amount' => ['currency_code' => 'DKK', 'value' => $value], 'time' => $time],
            'next_billing_time' => $next, 'outstanding_balance' => ['currency_code' => 'DKK', 'value' => '0.00'], 'failed_payments_count' => 0]];
    }

    public function test_start_creates_one_plan_per_price_and_a_subscription_bound_to_the_order(): void
    {
        [$sub, $start] = app(SubscriptionLifecycle::class)->start($this->order, 'https://club.test/return', 'https://club.test/cancel');
        $this->assertSame(['I-SUB1', 'pending'], [$sub->provider_subscription_ref, $sub->status]);
        $this->assertStringStartsWith('https://www.sandbox.paypal.com/', $start->redirectUrl);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/billing/plans')
            && $r['billing_cycles'][0]['frequency'] === ['interval_unit' => 'MONTH', 'interval_count' => 3]
            && $r['billing_cycles'][0]['pricing_scheme']['fixed_price'] === ['value' => '49.00', 'currency_code' => 'DKK']
            && $r['payment_preferences']['auto_bill_outstanding'] === false);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/billing/subscriptions') && $r['custom_id'] === $this->order->public_id && $r['plan_id'] === 'P-PLAN1');
        $this->assertSame('P-PLAN1', DB::table('commerce_price_gateway_refs')->where('price_id', Price::query()->value('id'))->value('provider_price_ref'));

        $order2 = $this->order->replicate(['public_id']);
        $order2->idempotency_key = hash('sha256', 'o2');
        $order2->save();
        app(SubscriptionLifecycle::class)->start($order2, 'https://x/r', 'https://x/c');
        Http::assertSentCount(1 + 1 + 1 + 1 + 1); // token, product, plan, subscription, subscription (plan reused)
    }

    public function test_an_active_paid_subscription_publishes_the_period_and_outstanding_balance_is_past_due(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        $this->remote = $this->paid('2027-01-01T10:00:00Z', '2027-04-01T10:00:00Z');
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertSame('active', $sub->fresh()->status);
        $period = OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->firstOrFail()->payload;
        $this->assertSame([4_900, 'DKK', '2027-01-01T10:00:00+00:00', '2027-04-01T10:00:00+00:00'], [$period['amount_minor'], $period['currency'], $period['period_start'], $period['period_end']]);

        $this->remote['billing_info']['outstanding_balance']['value'] = '49.00';
        $this->remote['billing_info']['failed_payments_count'] = 1;
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertSame('past_due', $sub->fresh()->status);
        $this->assertSame(1, OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->count());
    }

    public function test_cancel_keeps_the_paid_period_active_until_it_ends(): void
    {
        [$sub] = app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        $this->remote = $this->paid(now()->subDay()->toIso8601String(), now()->addMonths(3)->toIso8601String());
        app(SubscriptionLifecycle::class)->apply($sub->fresh());

        app(SubscriptionLifecycle::class)->cancel($sub->fresh(), atPeriodEnd: true);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/I-SUB1/cancel'));
        $this->assertSame(['active', true], [$sub->fresh()->status, $sub->fresh()->cancel_at_period_end], 'a cancellation never cuts the paid period');

        $this->travel(4)->months();
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->assertSame('canceled', $sub->fresh()->status);
    }

    public function test_statuses_and_webhook_routing(): void
    {
        $sub = Subscription::query()->create(['user_id' => $this->order->user_id, 'order_id' => $this->order->id, 'price_id' => Price::query()->value('id'),
            'gateway_account_id' => $this->account->id, 'provider_subscription_ref' => 'I-SUB1', 'status' => 'active']);
        foreach (['SUSPENDED' => 'suspended', 'EXPIRED' => 'expired', 'APPROVED' => 'pending'] as $paypal => $ours) {
            $this->remote = ['status' => $paypal];
            app(SubscriptionLifecycle::class)->apply($sub->fresh());
            $this->assertSame($ours, $sub->fresh()->status, $paypal);
        }
    }

    public function test_a_plan_is_reused_only_for_identical_terms(): void
    {
        app(SubscriptionLifecycle::class)->start($this->order, 'https://x/r', 'https://x/c');
        // Same price, different total (e.g. exclusive tax for another country): a new plan, never the cached one.
        $taxed = $this->order->replicate(['public_id']);
        $taxed->forceFill(['idempotency_key' => hash('sha256', 'taxed'), 'total_minor' => 6_125])->save();
        app(SubscriptionLifecycle::class)->start($taxed, 'https://x/r', 'https://x/c');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/billing/plans') && $r['billing_cycles'][0]['pricing_scheme']['fixed_price']['value'] === '61.25');
        $this->assertSame(2, DB::table('commerce_price_gateway_refs')->count());
    }
}
