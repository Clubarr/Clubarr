<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Stripe\ApiRequestor;
use Tests\TestCase;

class AdminTestCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GatewayAccount $account;

    private Price $price;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true]);
        $this->account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $product = new Product;
        $product->forceFill(['kind' => 'access', 'name' => 'Test pass', 'active' => true, 'visible' => 'members'])->save();
        $this->price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1234, 'tax_mode' => 'none', 'access_days' => 30, 'active' => true]);
    }

    public function test_admin_can_select_a_product_and_run_an_isolated_payment_at_its_server_price(): void
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->get('/admin/commerce/settings/test-center')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('CommerceTestCenter')->where('prices.0.id', $this->price->public_id)
            ->where('prices.0.amount', '12.34')->where('accounts.0.id', $this->account->public_id));

        foreach (['succeeded', 'failed', 'canceled'] as $outcome) {
            $this->post('/admin/commerce/settings/test-center/start', [
                'price' => $this->price->public_id, 'account' => $this->account->public_id,
                'outcome' => $outcome, 'confirmed' => true, 'amount' => 1,
            ])->assertRedirect('/admin/commerce/settings/test-center')->assertSessionHasNoErrors();
            $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page
                ->where('result.status', $outcome)->where('result.amount', '12.34')->where('result.currency', 'DKK')
                ->missing('result.provider_ref'));
        }

        foreach (['commerce_orders', 'commerce_payments', 'commerce_invoices', 'commerce_refunds', 'commerce_capacity_reservations', 'member_entitlements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_start_is_guarded_and_refuses_unavailable_prices_and_non_sandbox_accounts(): void
    {
        $data = ['price' => $this->price->public_id, 'account' => $this->account->public_id, 'outcome' => 'succeeded', 'confirmed' => true];
        $this->actingAs(User::factory()->create())->get('/admin/commerce/settings/test-center')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/commerce/settings/test-center/start', $data)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->account->update(['enabled' => false]);
        $this->post('/admin/commerce/settings/test-center/start', $data)->assertSessionHasErrors('account');
        $this->account->update(['enabled' => true]);
        $this->price->update(['active' => false]);
        $this->post('/admin/commerce/settings/test-center/start', $data)->assertSessionHasErrors('price');
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->get('/admin/commerce/settings/test-center')->assertNotFound();
        $this->assertDatabaseCount('commerce_orders', 0);
    }

    public function test_stripe_redirect_and_fresh_payment_verification_are_isolated_and_fail_closed(): void
    {
        $api = new FakeStripeApi;
        ApiRequestor::setHttpClient($api);
        try {
            $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'Stripe test', 'enabled' => true,
                'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop']]);
            $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 250, 'one_time' => true]);
            $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
                ->post('/admin/commerce/settings/test-center/start', ['price' => $this->price->public_id, 'account' => $account->public_id, 'confirmed' => true])
                ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
            $sent = $api->last()['params'];
            $reference = $sent['client_reference_id'];
            $this->assertStringStartsWith('admin-test:', $reference);
            $this->assertSame(1234, $sent['line_items'][0]['price_data']['unit_amount']);

            $api->session = ['payment_status' => 'paid', 'status' => 'complete', 'client_reference_id' => $reference, 'amount_total' => 1235];
            $this->post('/admin/commerce/settings/test-center/verify', ['provider_ref' => 'untrusted'])->assertSessionHasErrors('account');
            $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page->where('result.status', 'pending'));
            $api->session['amount_total'] = 1234;
            $api->session['livemode'] = true;
            $this->post('/admin/commerce/settings/test-center/verify')->assertSessionHasErrors('account');
            $api->session['livemode'] = false;
            $this->post('/admin/commerce/settings/test-center/verify')->assertSessionHasNoErrors();
            $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page->where('result.status', 'succeeded')->missing('result.provider_ref'));
            $this->assertDatabaseCount('commerce_orders', 0);
            $this->assertDatabaseCount('commerce_payments', 0);
            $this->actingAs(User::factory()->create(['is_admin' => true]))->post('/admin/commerce/settings/test-center/verify')->assertNotFound();
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_paypal_sandbox_approval_is_verified_without_a_clubarr_order(): void
    {
        $reference = '';
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) use (&$reference) {
            if ($request->url() === 'https://api-m.sandbox.paypal.com/v1/oauth2/token') {
                return Http::response(['access_token' => 'sandbox-token', 'expires_in' => 3600]);
            }
            if ($request->url() === 'https://api-m.sandbox.paypal.com/v2/checkout/orders') {
                $reference = $request['purchase_units'][0]['reference_id'];

                return Http::response(['id' => 'PPTEST1', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PPTEST1']]], 201);
            }
            $unit = ['reference_id' => $reference, 'amount' => ['currency_code' => 'DKK', 'value' => '12.34'], 'payee' => ['merchant_id' => 'MERCHANT1']];

            return match ($request->url()) {
                'https://api-m.sandbox.paypal.com/v2/checkout/orders/PPTEST1' => Http::response(['id' => 'PPTEST1', 'status' => 'APPROVED', 'purchase_units' => [$unit]]),
                'https://api-m.sandbox.paypal.com/v2/checkout/orders/PPTEST1/capture' => Http::response(['id' => 'PPTEST1', 'status' => 'COMPLETED', 'purchase_units' => [$unit + [
                    'payments' => ['captures' => [['id' => 'CAPTEST1', 'status' => 'COMPLETED', 'amount' => $unit['amount']]]],
                ]]], 201),
                default => Http::response([], 404),
            };
        });
        $account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'PayPal test', 'enabled' => true,
            'credentials' => ['client_id' => 'sandbox-client', 'client_secret' => 'sandbox-secret'], 'merchant_ref' => 'MERCHANT1']);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 1, 'one_time' => true]);
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings/test-center/start', ['price' => $this->price->public_id, 'account' => $account->public_id, 'confirmed' => true])
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=PPTEST1');
        $this->assertStringStartsWith('admin-test:', $reference);
        $this->post('/admin/commerce/settings/test-center/verify')->assertSessionHasNoErrors();
        $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page->where('result.status', 'succeeded')->where('result.amount', '12.34'));
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseCount('member_entitlements', 0);
    }

    public function test_fake_refund_scenario_verifies_capture_and_refund_without_financial_records(): void
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings/test-center/start', [
                'price' => $this->price->public_id, 'account' => $this->account->public_id,
                'outcome' => 'refunded', 'confirmed' => true,
            ])->assertRedirect('/admin/commerce/settings/test-center')->assertSessionHasNoErrors();
        $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page
            ->where('result.status', 'refunded')->where('result.amount', '12.34')
            ->where('result.steps', ['succeeded', 'refunded'])->missing('result.provider_ref'));
        foreach (['commerce_orders', 'commerce_payments', 'commerce_refunds', 'commerce_invoices', 'member_entitlements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_fake_subscription_scenario_verifies_renewal_failure_and_cancellation_without_member_records(): void
    {
        $product = Product::query()->forceCreate(['kind' => 'subscription', 'name' => 'Monthly diagnostic', 'active' => true, 'visible' => 'members']);
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1234, 'tax_mode' => 'none', 'interval' => 'month', 'interval_count' => 1, 'active' => true]);
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page->where('subscriptionPrices.0.id', $price->public_id));
        $this->post('/admin/commerce/settings/test-center/start', [
            'price' => $price->public_id, 'account' => $this->account->public_id, 'outcome' => 'subscription', 'confirmed' => true,
        ])->assertRedirect('/admin/commerce/settings/test-center')->assertSessionHasNoErrors();
        $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page
            ->where('result.status', 'canceled')->where('result.steps', ['active', 'renewed', 'past_due', 'canceled']));
        foreach (['commerce_orders', 'commerce_payments', 'commerce_subscriptions', 'commerce_invoices', 'member_entitlements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 1);
    }
}
