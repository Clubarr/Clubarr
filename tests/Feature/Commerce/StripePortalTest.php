<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\ApiRequestor;
use Tests\TestCase;

/** UI §3.3 "Manage payment method": the Stripe billing portal for the member's own subscription, customer taken from Stripe. */
class StripePortalTest extends TestCase
{
    use RefreshDatabase;

    private FakeStripeApi $api;

    private User $member;

    private Subscription $sub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStripeApi;
        ApiRequestor::setHttpClient($this->api);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'webhook_secret' => 'whsec_x1234567890', 'merchant_ref' => 'acct_test_123']);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members']);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month']);
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $account->id, 'idempotency_key' => hash('sha256', 'o'),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => []]);
        $this->sub = Subscription::query()->create(['user_id' => $this->member->id, 'order_id' => $order->id, 'price_id' => $price->id, 'gateway_account_id' => $account->id,
            'provider_subscription_ref' => 'sub_test_1', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function test_the_member_opens_the_portal_for_the_customer_stripe_reports(): void
    {
        $this->actingAs($this->member)->get('/my-billing')->assertInertia(fn ($p) => $p->where('subscriptions.0.canManagePayment', true));
        $this->post("/my-billing/subscriptions/{$this->sub->public_id}/portal", [], ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://billing.stripe.com/p/session/test_1');
        $sent = $this->api->last();
        $this->assertSame(['POST /v1/billing_portal/sessions', 'cus_test_1'], [$sent['call'], $sent['params']['customer']]);
        $this->assertSame(route('filament.app.studio.billing'), $sent['params']['return_url']);
    }

    public function test_nobody_else_and_no_live_or_unfinished_subscription_gets_a_portal(): void
    {
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->post("/my-billing/subscriptions/{$this->sub->public_id}/portal")->assertNotFound();

        $this->api->subscription = ['livemode' => true];
        $this->actingAs($this->member)->post("/my-billing/subscriptions/{$this->sub->public_id}/portal")->assertSessionHasErrors('subscription');

        Subscription::query()->whereKey($this->sub->id)->update(['provider_subscription_ref' => 'cs_test_1']);
        $this->get('/my-billing')->assertInertia(fn ($p) => $p->where('subscriptions.0.canManagePayment', false));
        $this->post("/my-billing/subscriptions/{$this->sub->public_id}/portal")->assertNotFound();
    }
}
