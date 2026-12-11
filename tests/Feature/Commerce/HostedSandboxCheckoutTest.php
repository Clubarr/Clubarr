<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Outbox;
use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Tests\TestCase;

class HostedSandboxCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private GatewayAccount $account;

    private Price $price;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_sandbox_fulfilment' => true, 'clubarr.commerce_fake_gateway' => true, 'clubarr.commerce_capacity' => true]);
        $settings = ['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1'];
        foreach (ConsentVersions::DOCUMENTS as $doc) {
            $page = SitePage::query()->create(['title' => ucfirst($doc), 'slug' => $doc, 'body' => "The {$doc} text.", 'published' => true]);
            $settings["commerce_legal_{$doc}_page"] = (string) $page->id;
        }
        app(SiteSettings::class)->set($settings);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true,
            'credentials' => [], 'webhook_secret' => 'whsec_test_secret_value', 'merchant_ref' => 'fake-merchant']);
        $this->account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $product = new Product(['name' => 'Access pass', 'description' => 'Thirty days', 'visible' => 'members', 'eligibility' => ['audience' => 'all', 'max_per_member' => null, 'groups' => []]]);
        $product->kind = 'access';
        $product->save();
        $this->price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12_500, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        User::factory()->create(['is_admin' => true]); // setup finished: without an admin every page leads to setup
        $this->member = User::factory()->create(['email_verified_at' => now()]);
    }

    private function consents(): array
    {
        return array_map(fn (array $v) => $v['hash'], app(ConsentVersions::class)->current());
    }

    private function profile(): void
    {
        $this->actingAs($this->member)->post('/store/billing-profile', ['name' => 'Anna Buyer', 'line1' => 'Main street 1', 'postal_code' => '8000', 'city' => 'Aarhus', 'country' => 'dk'])->assertSessionHasNoErrors();
    }

    private function checkout(string $key = 'req-1'): TestResponse
    {
        return $this->actingAs($this->member)->post("/store/checkout/{$this->price->public_id}", ['accepted' => $this->consents(), 'request_key' => $key]);
    }

    private function stripeAccount(): GatewayAccount
    {
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'Stripe test', 'enabled' => true,
            'merchant_ref' => 'acct_test_123', 'last_test_ok' => true, 'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop']]);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 250, 'one_time' => true]);

        return $account;
    }

    private function prepareMember(): void
    {
        $this->member->forceFill(['access_expires_at' => now()->addDays(10)->startOfSecond()])->save();
        $server = MediaServer::query()->create(['type' => 'silo', 'name' => 'Sandbox server', 'url' => 'http://example.test', 'api_key' => 'test-only']);
        $this->member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'test-member', 'status' => AccountStatus::Active]);
        $this->profile();
    }

    private function submitHosted(GatewayAccount $account): TestResponse
    {
        return $this->actingAs($this->member)->post("/store/checkout/{$this->price->public_id}", [
            'accepted' => $this->consents(), 'request_key' => 'hosted-test', 'sandbox_account' => $account->public_id,
        ]);
    }

    public function test_hosted_checkout_is_disabled_by_default_and_restricted_to_explicit_test_member(): void
    {
        $this->prepareMember();
        $account = $this->stripeAccount();
        $api = new FakeStripeApi;
        ApiRequestor::setHttpClient($api);
        try {
            $this->get("/store/checkout/{$this->price->public_id}")->assertInertia(fn ($p) => $p->where('hostedSandboxAccounts', []));
            $this->submitHosted($account)->assertSessionHasErrors('checkout');
            config(['clubarr.commerce_provider_sandbox_checkout' => true, 'clubarr.commerce_sandbox_test_member_email' => 'different@example.test']);
            $this->submitHosted($account)->assertSessionHasErrors('checkout');
            $this->assertSame([], $api->calls());
            $this->assertDatabaseCount('commerce_orders', 0);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_pinned_stripe_sandbox_checkout_runs_real_order_pipeline_and_local_access_extension(): void
    {
        $this->prepareMember();
        $end = $this->member->fresh()->access_expires_at;
        $account = $this->stripeAccount();
        config(['clubarr.commerce_provider_sandbox_checkout' => true, 'clubarr.commerce_sandbox_test_member_email' => $this->member->email]);
        SellerProfile::query()->create(['legal_name' => 'Test seller', 'address' => 'Test address', 'country' => 'DK', 'receipt_prefix' => 'TEST', 'active_from' => now()->subDay()]);
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $api = new FakeStripeApi;
        ApiRequestor::setHttpClient($api);
        try {
            $this->get("/store/checkout/{$this->price->public_id}")->assertInertia(fn ($p) => $p->where('hostedSandboxAccounts.0.id', $account->public_id));
            $this->submitHosted($account)->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
            $order = Order::query()->sole();
            $this->assertSame($account->id, $order->gateway_account_id);
            $this->assertSame('pending', $order->status);
            $this->assertDatabaseCount('commerce_consents', 3);
            $this->assertDatabaseHas('commerce_capacity', ['reserved' => 1, 'used' => 0]);

            $api->session = ['payment_status' => 'paid', 'status' => 'complete', 'client_reference_id' => $order->public_id, 'amount_total' => 12501];
            $this->get("/store/return/{$order->public_id}")->assertOk();
            $this->assertSame('pending', $order->fresh()->status);
            $this->assertDatabaseCount('commerce_payments', 0);

            $api->session['amount_total'] = 12500;
            $this->get("/store/return/{$order->public_id}")->assertOk();
            app(Outbox::class)->runDue();

            $this->assertSame('fulfilled', $order->fresh()->status);
            $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'amount_minor' => 12500, 'fee_minor' => 412]);
            $this->assertDatabaseHas('commerce_payment_transaction_refs', ['type' => 'stripe_charge', 'provider_ref' => 'ch_1']);
            $this->assertDatabaseHas('commerce_invoices', ['order_id' => $order->id, 'kind' => 'receipt', 'gross_minor' => 12500]);
            $this->assertDatabaseHas('commerce_capacity', ['reserved' => 0, 'used' => 1]);
            $this->assertTrue($this->member->fresh()->access_expires_at->eq($end->copy()->addDays(30)));
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_changed_merchant_pin_refuses_checkout_before_creating_an_order(): void
    {
        $this->prepareMember();
        $account = $this->stripeAccount();
        $account->update(['merchant_ref' => 'acct_other']);
        config(['clubarr.commerce_provider_sandbox_checkout' => true, 'clubarr.commerce_sandbox_test_member_email' => $this->member->email]);
        $api = new FakeStripeApi;
        ApiRequestor::setHttpClient($api);
        try {
            $this->submitHosted($account)->assertSessionHasErrors('checkout');
            $this->assertDatabaseCount('commerce_orders', 0);
            $this->assertNotContains('POST /v1/checkout/sessions', $api->calls());
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_pinned_paypal_sandbox_checkout_extends_access_only_after_verified_capture(): void
    {
        $this->prepareMember();
        $end = $this->member->fresh()->access_expires_at;
        $account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'PayPal test', 'enabled' => true,
            'merchant_ref' => 'MERCHANT1', 'last_test_ok' => true, 'credentials' => ['client_id' => 'sandbox-client', 'client_secret' => 'sandbox-secret']]);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 1, 'one_time' => true]);
        config(['clubarr.commerce_provider_sandbox_checkout' => true, 'clubarr.commerce_sandbox_test_member_email' => $this->member->email,
            'clubarr.commerce_paypal_merchant_probe' => true]);
        $this->get("/store/checkout/{$this->price->public_id}")->assertInertia(fn ($p) => $p->where('hostedSandboxAccounts', []));
        $this->submitHosted($account)->assertSessionHasErrors('checkout');
        $this->assertDatabaseCount('commerce_orders', 0);
        config(['clubarr.commerce_paypal_hosted_sandbox' => true]);
        SellerProfile::query()->create(['legal_name' => 'Test seller', 'address' => 'Test address', 'country' => 'DK', 'receipt_prefix' => 'TEST', 'active_from' => now()->subDay()]);
        app(CapacityReservations::class)->setLimit($this->price->product, 1);

        $probe = [];
        $checkout = [];
        $status = 'CREATED';
        $merchant = 'MERCHANT1';
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) use (&$probe, &$checkout, &$status, &$merchant) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/v1/oauth2/token') {
                return Http::response(['access_token' => 'sandbox-token', 'expires_in' => 3600]);
            }
            if ($path === '/v2/checkout/orders') {
                $unit = $request['purchase_units'][0];
                if (str_starts_with($unit['reference_id'], 'merchant-probe:')) {
                    $probe = $unit;

                    return Http::response(['id' => 'PROBE1'], 201);
                }
                $checkout = $unit;

                return Http::response(['id' => 'PPORDER1', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PPORDER1']]], 201);
            }
            if ($path === '/v2/checkout/orders/PROBE1') {
                return Http::response(['id' => 'PROBE1', 'status' => 'CREATED', 'purchase_units' => [$probe + ['payee' => ['merchant_id' => 'MERCHANT1']]]]);
            }
            if ($path === '/v2/checkout/orders/PPORDER1/capture') {
                $status = 'COMPLETED';
            }
            $unit = $checkout + ['payee' => ['merchant_id' => $merchant]];
            if ($status === 'COMPLETED') {
                $unit['payments'] = ['captures' => [['id' => 'CAPTURE1', 'status' => 'COMPLETED', 'amount' => $unit['amount']]]];
            }

            return Http::response(['id' => 'PPORDER1', 'status' => $status, 'purchase_units' => [$unit]]);
        });

        $this->get("/store/checkout/{$this->price->public_id}")->assertInertia(fn ($p) => $p->where('hostedSandboxAccounts.0.gateway', 'paypal'));
        $this->submitHosted($account)->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=PPORDER1');
        $order = Order::query()->sole();
        $this->assertSame('pending', $order->status);
        $this->assertSame($order->public_id, $checkout['reference_id']);
        $this->assertDatabaseCount('commerce_payments', 0);
        $status = 'APPROVED';
        $merchant = 'OTHER';
        $this->get("/store/return/{$order->public_id}")->assertOk();
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
        $this->assertSame('pending', $order->fresh()->status);

        $merchant = 'MERCHANT1';
        $this->get("/store/return/{$order->public_id}")->assertOk();
        app(Outbox::class)->runDue();

        $this->assertSame('fulfilled', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'amount_minor' => 12500]);
        $this->assertDatabaseHas('commerce_payment_transaction_refs', ['type' => 'paypal_capture', 'provider_ref' => 'CAPTURE1']);
        $this->assertDatabaseHas('commerce_invoices', ['order_id' => $order->id, 'kind' => 'receipt', 'gross_minor' => 12500]);
        $this->assertTrue($this->member->fresh()->access_expires_at->eq($end->copy()->addDays(30)));
    }
}
