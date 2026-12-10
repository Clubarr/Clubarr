<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Checkout\StartCheckout;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\InvalidWebhook;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Money;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/** Stripe adapter against a recorded fake of the Stripe API: no network, no real keys, no money. */
class StripeGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_testsecretvalue1234567890';

    private FakeStripeApi $api;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStripeApi;
        ApiRequestor::setHttpClient($this->api);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function account(): GatewayAccount
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/gateways', ['gateway' => 'stripe', 'label' => 'Stripe test', 'secret_key' => 'sk_test_51abcdefghijklmnop', 'webhook_secret' => self::SECRET])
            ->assertSessionHasNoErrors();

        return GatewayAccount::query()->where('gateway', 'stripe')->firstOrFail();
    }

    private function signed(array $event): Request
    {
        $body = json_encode($event);
        $t = now()->getTimestamp();
        $request = Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $request->headers->set('Stripe-Signature', 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, self::SECRET));

        return $request;
    }

    public function test_only_test_mode_keys_are_accepted_and_secrets_stay_encrypted(): void
    {
        $this->assertContains('stripe', app(GatewayRegistry::class)->available());
        $session = ['clubarr.reauthenticated_at' => now()->getTimestamp()];
        $this->actingAs($this->admin)->withSession($session)->post('/admin/commerce/gateways', ['gateway' => 'stripe', 'label' => 'Live', 'secret_key' => 'sk_live_51abcdefghijklmnop', 'webhook_secret' => self::SECRET])
            ->assertSessionHasErrors('secret_key');
        $this->post('/admin/commerce/gateways', ['gateway' => 'stripe', 'label' => 'X', 'secret_key' => 'sk_test_51abcdefghijklmnop', 'webhook_secret' => 'nope'])
            ->assertSessionHasErrors('webhook_secret');

        $account = $this->account();
        $raw = DB::table('commerce_gateway_accounts')->where('id', $account->id)->first();
        $this->assertStringNotContainsString('sk_test_', (string) $raw->credentials);
        $this->assertSame('sk_test_51abcdefghijklmnop', $account->credentials['secret_key']);
        $this->assertTrue($account->currencies()->where('currency', 'DKK')->where('min_amount_minor', 250)->exists());
        $this->get('/admin/commerce/settings')->assertInertia(fn ($page) => $page->where('gateways.0.gateway', 'stripe')->missing('gateways.0.credentials'));
    }

    public function test_connection_test_identifies_the_account_without_moving_money(): void
    {
        $account = $this->account();
        $this->post("/admin/commerce/gateways/{$account->public_id}/test")->assertSessionHasNoErrors();
        $this->assertSame(['acct_test_123', true], [$account->fresh()->merchant_ref, $account->fresh()->last_test_ok]);
        $this->assertSame(['GET /v1/account'], $this->api->calls());
    }

    public function test_checkout_session_is_server_priced_and_idempotent(): void
    {
        $start = app(GatewayRegistry::class)->get('stripe')->createCheckout($this->account(), new CheckoutRequest(
            '01JORDERREFERENCE000000000', Money::of(12_500, 'DKK'), 'Access pass', 'https://club.test/return', 'https://club.test/cancel', 'order:01JORDER'));

        $this->assertSame(['cs_test_1', 'https://checkout.stripe.com/c/pay/cs_test_1'], [$start->providerRef, $start->redirectUrl]);
        $sent = $this->api->last();
        $this->assertSame('POST /v1/checkout/sessions', $sent['call']);
        $this->assertSame(['payment', '01JORDERREFERENCE000000000', 12_500, 'dkk', 'Access pass'], [$sent['params']['mode'], $sent['params']['client_reference_id'],
            $sent['params']['line_items'][0]['price_data']['unit_amount'], $sent['params']['line_items'][0]['price_data']['currency'], $sent['params']['line_items'][0]['price_data']['product_data']['name']]);
        $this->assertContains('Idempotency-Key: order:01JORDER', $sent['headers']);
    }

    public function test_payment_state_comes_from_a_fresh_session_fetch(): void
    {
        $account = $this->account();
        $stripe = app(GatewayRegistry::class)->get('stripe');
        $this->api->session = ['payment_status' => 'unpaid', 'status' => 'open'];
        $this->assertSame('pending', $stripe->fetchPayment($account, 'cs_test_1')->status);
        $this->api->session = ['payment_status' => 'unpaid', 'status' => 'expired'];
        $this->assertSame('canceled', $stripe->fetchPayment($account, 'cs_test_1')->status);
        $this->api->session = ['payment_status' => 'paid', 'status' => 'complete'];
        $payment = $stripe->fetchPayment($account, 'cs_test_1');
        $this->assertSame(['succeeded', '01JORDERREFERENCE000000000', 'sandbox'], [$payment->status, $payment->orderReference, $payment->environment]);
        $this->assertTrue(Money::of(12_500, 'DKK')->equals($payment->amount));
        $this->api->session = ['payment_status' => 'paid', 'status' => 'complete', 'livemode' => true];
        $this->assertSame('live', $stripe->fetchPayment($account, 'cs_test_1')->environment, 'a live payment never matches a sandbox account');
    }

    public function test_webhook_signatures_and_mode_are_verified(): void
    {
        $account = $this->account();
        $stripe = app(GatewayRegistry::class)->get('stripe');
        $event = ['id' => 'evt_1', 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false, 'data' => ['object' => ['id' => 'cs_test_1', 'object' => 'checkout.session']]];
        $verified = $stripe->verifyWebhook($account, $this->signed($event));
        $this->assertSame(['evt_1', 'checkout.session.completed'], [$verified->providerEventId, $verified->type]);

        $bad = $this->signed($event);
        $bad->headers->set('Stripe-Signature', 't=1,v1='.str_repeat('0', 64));
        try {
            $stripe->verifyWebhook($account, $bad);
            $this->fail('bad signature accepted');
        } catch (InvalidWebhook) {
        }
        $this->expectException(InvalidWebhook::class);
        $stripe->verifyWebhook($account, $this->signed(['livemode' => true] + $event));
    }

    public function test_refund_uses_the_payment_intent_of_the_session(): void
    {
        $account = $this->account();
        $this->api->session = ['payment_status' => 'paid', 'status' => 'complete'];
        $refund = app(GatewayRegistry::class)->get('stripe')->refund($account, 'cs_test_1', Money::of(2_500, 'DKK'), 'refund-1');
        $this->assertSame(['re_1', 'succeeded'], [$refund->providerRefundRef, $refund->status]);
        $sent = $this->api->last();
        $this->assertSame(['POST /v1/refunds', 'pi_1', 2_500], [$sent['call'], $sent['params']['payment_intent'], $sent['params']['amount']]);
    }

    public function test_a_signed_checkout_completed_webhook_settles_the_order(): void
    {
        $account = $this->account();
        $buyer = User::factory()->create(['email_verified_at' => now()]);
        $order = Order::query()->create(['user_id' => $buyer->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'total_minor' => 12_500, 'gateway_account_id' => $account->id, 'checkout_ref' => 'cs_test_1',
            'idempotency_key' => hash('sha256', 'k'), 'snapshot' => ['product' => ['name' => 'Pass']], 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'],
            'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
        $this->api->session = ['payment_status' => 'paid', 'status' => 'complete', 'client_reference_id' => $order->public_id];

        $event = ['id' => 'evt_9', 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false, 'data' => ['object' => ['id' => 'cs_test_1', 'object' => 'checkout.session']]];
        $request = $this->signed($event);
        $this->call('POST', "/api/commerce/webhooks/stripe/{$account->public_id}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $request->headers->get('Stripe-Signature')], $request->getContent())
            ->assertOk();
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_the_store_does_not_check_out_through_stripe_until_supported(): void
    {
        $this->account();
        $this->assertNull(app(StartCheckout::class)->account('DKK'));
    }
}

/** Minimal Stripe API double: answers the endpoints the adapter uses and records every request. */
final class FakeStripeApi implements ClientInterface
{
    /** @var array<string, mixed> */
    public array $session = [];

    /** @var list<array{call: string, params: array<string, mixed>, headers: list<string>}> */
    private array $requests = [];

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['call' => strtoupper($method).' '.$path, 'params' => $params, 'headers' => $headers];
        $body = match (true) {
            $path === '/v1/account' => ['id' => 'acct_test_123', 'object' => 'account'],
            $path === '/v1/checkout/sessions' => ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'],
            str_starts_with($path, '/v1/checkout/sessions/') => $this->session + ['id' => 'cs_test_1', 'object' => 'checkout.session', 'amount_total' => 12_500,
                'currency' => 'dkk', 'client_reference_id' => '01JORDERREFERENCE000000000', 'livemode' => false, 'payment_intent' => 'pi_1'],
            $path === '/v1/refunds' => ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => (int) ($params['amount'] ?? 0), 'currency' => 'dkk'],
            default => ['error' => ['message' => 'not faked: '.$path]],
        };

        return [json_encode($body), isset($body['error']) ? 404 : 200, []];
    }

    /** @return list<string> */
    public function calls(): array
    {
        return array_column($this->requests, 'call');
    }

    /** @return array{call: string, params: array<string, mixed>, headers: list<string>} */
    public function last(): array
    {
        return end($this->requests);
    }
}
