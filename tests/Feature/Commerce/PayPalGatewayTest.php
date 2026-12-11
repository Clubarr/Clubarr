<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\InvalidWebhook;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\CaptureRecoveryEffects;
use App\Commerce\Support\Money;
use App\Models\User;
use App\Plugins\Sdk\EffectIntent;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** PayPal adapter (Orders v2, sandbox only) against faked HTTP: no network, no money. */
class PayPalGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api-m.sandbox.paypal.com';

    private User $admin;

    private string $orderStatus = 'CREATED';

    private ?string $captureStatus = null;

    private string $verification = 'SUCCESS';

    private string $merchant = 'MERCHANT1';

    private string $reference = '01JORDERREFERENCE000000000';

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (! str_starts_with($request->url(), self::API)) {
                return Http::response(['error' => 'live host used'], 500);
            }

            return match (true) {
                $path === '/v1/oauth2/token' => Http::response(['access_token' => 'A21-token', 'expires_in' => 32400, 'app_id' => 'APP-80W']),
                $path === '/v2/checkout/orders' => $this->created($request),
                $path === '/v2/checkout/orders/PPORDER1/capture' => $this->captured(),
                $path === '/v2/checkout/orders/PPORDER1' => Http::response($this->order()),
                $path === '/v2/payments/captures/CAP1/refund' => Http::response(['id' => 'REF1', 'status' => 'COMPLETED', 'amount' => ['value' => '25.00', 'currency_code' => 'DKK']], 201),
                $path === '/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => $this->verification]),
                default => Http::response(['name' => 'NOT_FAKED', 'path' => $path], 404),
            };
        });
    }

    private function created(HttpRequest $request)
    {
        if (str_starts_with((string) $request['purchase_units'][0]['reference_id'], 'merchant-probe:')) {
            $this->reference = $request['purchase_units'][0]['reference_id'];
        }

        return Http::response(['id' => 'PPORDER1', 'status' => 'PAYER_ACTION_REQUIRED',
            'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PPORDER1']]], 201);
    }

    private function order(): array
    {
        $unit = ['reference_id' => $this->reference, 'amount' => str_starts_with($this->reference, 'merchant-probe:') ? ['currency_code' => 'USD', 'value' => '1.00'] : ['currency_code' => 'DKK', 'value' => '125.00'], 'payee' => ['merchant_id' => $this->merchant]];
        if ($this->captureStatus !== null) {
            $unit['payments'] = ['captures' => [['id' => 'CAP1', 'status' => $this->captureStatus, 'amount' => ['currency_code' => 'DKK', 'value' => '125.00']]]];
        }

        return ['id' => 'PPORDER1', 'status' => $this->orderStatus, 'purchase_units' => [$unit]];
    }

    private function captured()
    {
        $this->orderStatus = 'COMPLETED';
        $this->captureStatus ??= 'COMPLETED';

        return Http::response($this->order(), 201);
    }

    private function account(): GatewayAccount
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/gateways', ['gateway' => 'paypal', 'label' => 'PayPal sandbox', 'client_id' => 'AbCdEf123456_client', 'client_secret' => 'EFgh789_secret_value', 'webhook_id' => '8PT597110X687430LKGECATA'])
            ->assertSessionHasNoErrors();

        return GatewayAccount::query()->where('gateway', 'paypal')->firstOrFail();
    }

    public function test_account_requires_sandbox_credentials_and_keeps_them_encrypted(): void
    {
        $this->assertContains('paypal', app(GatewayRegistry::class)->available());
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/gateways', ['gateway' => 'paypal', 'label' => 'X', 'client_id' => 'abc'])->assertSessionHasErrors(['client_secret', 'webhook_id']);
        $account = $this->account();
        $raw = DB::table('commerce_gateway_accounts')->where('id', $account->id)->first();
        $this->assertStringNotContainsString('EFgh789', (string) $raw->credentials);
        $this->assertSame('sandbox', $account->environment);
        $this->assertTrue($account->currencies()->where('currency', 'DKK')->exists());
        $this->assertFalse($account->currencies()->where('currency', 'HUF')->exists(), 'HUF needs whole units at PayPal');
    }

    public function test_connection_test_gets_a_token_without_moving_money(): void
    {
        $account = $this->account();
        $this->post("/admin/commerce/gateways/{$account->public_id}/test")->assertSessionHasNoErrors();
        $this->assertTrue($account->fresh()->last_test_ok);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/oauth2/token') && $r->hasHeader('Authorization', 'Basic '.base64_encode('AbCdEf123456_client:EFgh789_secret_value')));
    }

    public function test_checkout_creates_an_order_priced_on_the_server(): void
    {
        $start = app(GatewayRegistry::class)->get('paypal')->createCheckout($this->account(), new CheckoutRequest(
            '01JORDERREFERENCE000000000', Money::of(12_500, 'DKK'), 'Access pass', 'https://club.test/return', 'https://club.test/cancel', 'order:01JORDER'));
        $this->assertSame(['PPORDER1', 'https://www.sandbox.paypal.com/checkoutnow?token=PPORDER1'], [$start->providerRef, $start->redirectUrl]);
        Http::assertSent(function (HttpRequest $r) {
            if (! str_ends_with($r->url(), '/v2/checkout/orders')) {
                return false;
            }
            $unit = $r['purchase_units'][0];

            return $r['intent'] === 'CAPTURE' && $unit['reference_id'] === '01JORDERREFERENCE000000000' && $unit['amount'] === ['currency_code' => 'DKK', 'value' => '125.00']
                && $r->hasHeader('PayPal-Request-Id', 'order:01JORDER');
        });
    }

    public function test_an_approved_order_is_captured_idempotently_and_settles_from_the_capture(): void
    {
        $account = $this->account();
        $paypal = app(GatewayRegistry::class)->get('paypal');
        $this->assertSame('pending', $paypal->fetchPayment($account, 'PPORDER1')->status, 'not approved yet');

        $this->orderStatus = 'APPROVED';
        $payment = $paypal->fetchPayment($account, 'PPORDER1');
        $this->assertSame(['succeeded', '01JORDERREFERENCE000000000', 'MERCHANT1', 'sandbox'], [$payment->status, $payment->orderReference, $payment->merchantRef, $payment->environment]);
        $this->assertTrue(Money::of(12_500, 'DKK')->equals($payment->amount));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture') && $r->hasHeader('PayPal-Request-Id', 'capture:PPORDER1'));
    }

    public function test_a_declined_capture_fails_the_payment(): void
    {
        $account = $this->account();
        $this->orderStatus = 'APPROVED';
        $this->captureStatus = 'DECLINED';
        $this->assertSame('failed', app(GatewayRegistry::class)->get('paypal')->fetchPayment($account, 'PPORDER1')->status);
    }

    public function test_webhooks_are_verified_by_postback(): void
    {
        $account = $this->account();
        $paypal = app(GatewayRegistry::class)->get('paypal');
        $body = json_encode(['id' => 'WH-1', 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => ['id' => 'PPORDER1']]);
        $request = Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        foreach (['transmission-id' => 'T1', 'transmission-time' => now()->toIso8601String(), 'transmission-sig' => 'sig', 'cert-url' => 'https://api.sandbox.paypal.com/cert.pem', 'auth-algo' => 'SHA256withRSA'] as $h => $v) {
            $request->headers->set('PAYPAL-'.$h, $v);
        }
        $event = $paypal->verifyWebhook($account, $request);
        $this->assertSame(['WH-1', 'CHECKOUT.ORDER.APPROVED'], [$event->providerEventId, $event->type]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/verify-webhook-signature') && $r['webhook_id'] === '8PT597110X687430LKGECATA' && $r['webhook_event']['id'] === 'WH-1');

        $this->verification = 'FAILURE';
        $this->expectException(InvalidWebhook::class);
        $paypal->verifyWebhook($account, $request);
    }

    public function test_refund_uses_the_capture(): void
    {
        $account = $this->account();
        $this->orderStatus = 'COMPLETED';
        $this->captureStatus = 'COMPLETED';
        $refund = app(GatewayRegistry::class)->get('paypal')->refund($account, 'PPORDER1', Money::of(2_500, 'DKK'), 'refund-1');
        $this->assertSame(['REF1', 'succeeded'], [$refund->providerRefundRef, $refund->status]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/captures/CAP1/refund') && $r['amount'] === ['value' => '25.00', 'currency_code' => 'DKK']);
    }

    public function test_an_order_approved_webhook_settles_the_order(): void
    {
        $account = $this->account();
        $buyer = User::factory()->create(['email_verified_at' => now()]);
        $order = Order::query()->create(['user_id' => $buyer->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'total_minor' => 12_500, 'gateway_account_id' => $account->id, 'checkout_ref' => 'PPORDER1',
            'idempotency_key' => hash('sha256', 'k'), 'snapshot' => ['product' => ['name' => 'Pass']], 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'],
            'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
        $this->orderStatus = 'APPROVED';
        $this->reference = $order->public_id;

        $body = json_encode(['id' => 'WH-2', 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => ['id' => 'PPORDER1']]);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYPAL_TRANSMISSION_ID' => 'T2', 'HTTP_PAYPAL_TRANSMISSION_TIME' => now()->toIso8601String(),
            'HTTP_PAYPAL_TRANSMISSION_SIG' => 'sig', 'HTTP_PAYPAL_CERT_URL' => 'https://api.sandbox.paypal.com/cert.pem', 'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA'];
        $this->call('POST', "/api/commerce/webhooks/paypal/{$account->public_id}", [], [], [], $headers, $body)->assertOk();
        $this->assertSame('paid', $order->fresh()->status);

        // A different order reference from PayPal never settles another order.
        Order::query()->whereKey($order->id)->update(['status' => 'pending', 'paid_at' => null]);
        $this->reference = '01JSOMEOTHERORDER000000000';
        $this->orderStatus = 'COMPLETED';
        $body = json_encode(['id' => 'WH-3', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['id' => 'CAP1', 'supplementary_data' => ['related_ids' => ['order_id' => 'PPORDER1']]]]);
        $this->call('POST', "/api/commerce/webhooks/paypal/{$account->public_id}", [], [], [], $headers, $body)->assertOk();
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_opt_in_merchant_probe_pins_payee_without_capturing_or_approving(): void
    {
        config(['clubarr.commerce_paypal_merchant_probe' => true]);
        $account = $this->account();
        $this->post("/admin/commerce/gateways/{$account->public_id}/test")->assertSessionHasNoErrors();
        $this->assertSame('MERCHANT1', $account->fresh()->merchant_ref);
        $this->assertTrue($account->fresh()->last_test_ok);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->assertDatabaseCount('commerce_payments', 0);

        $this->merchant = 'OTHER_MERCHANT';
        $this->post("/admin/commerce/gateways/{$account->public_id}/test")->assertSessionHasNoErrors();
        $this->assertSame('MERCHANT1', $account->fresh()->merchant_ref);
        $this->assertFalse($account->fresh()->last_test_ok);
    }

    public function test_pinned_merchant_mismatch_is_rejected_before_capture(): void
    {
        $account = $this->account();
        $account->update(['merchant_ref' => 'MERCHANT1']);
        $this->merchant = 'OTHER_MERCHANT';
        $this->orderStatus = 'APPROVED';

        try {
            app(GatewayRegistry::class)->get('paypal')->fetchPayment($account, 'PPORDER1');
            $this->fail('A mismatched merchant must not be captured.');
        } catch (RuntimeException) {
            Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
        }
    }

    public function test_local_order_mismatch_is_rejected_before_capture(): void
    {
        $account = $this->account();
        $buyer = User::factory()->create();
        Order::query()->create(['user_id' => $buyer->id, 'status' => 'pending', 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'total_minor' => 12_500, 'gateway_account_id' => $account->id, 'checkout_ref' => 'PPORDER1',
            'idempotency_key' => hash('sha256', 'wrong-reference'), 'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
        $this->orderStatus = 'APPROVED';

        try {
            app(GatewayRegistry::class)->get('paypal')->fetchPayment($account, 'PPORDER1');
            $this->fail('An unrelated order must not be captured.');
        } catch (RuntimeException) {
            Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
        }
        $this->assertDatabaseCount('commerce_payments', 0);
    }

    public function test_read_only_payment_observation_never_captures_an_approved_paypal_order(): void
    {
        $account = $this->account();
        $this->orderStatus = 'APPROVED';
        $payment = app(GatewayRegistry::class)->get('paypal')->observePayment($account, 'PPORDER1');

        $this->assertSame('pending', $payment->status);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
    }

    public function test_expired_paypal_order_is_never_captured_by_settlement_or_reconciliation(): void
    {
        $account = $this->account();
        $account->update(['merchant_ref' => 'MERCHANT1', 'enabled' => true]);
        $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'expired',
            'payment_source' => 'gateway', 'gateway_account_id' => $account->id, 'checkout_ref' => 'PPORDER1',
            'currency' => 'DKK', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'total_minor' => 12500,
            'idempotency_key' => hash('sha256', 'expired-paypal'), 'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => []]);
        $this->reference = $order->public_id;
        $this->orderStatus = 'APPROVED';

        $this->assertSame('expired', app(SettleCheckout::class)->settle($order));
        $this->artisan('clubarr:commerce-reconcile')->assertSuccessful();

        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseHas('commerce_orders', ['id' => $order->id, 'status' => 'expired']);
    }

    public function test_late_paypal_capture_is_recorded_for_review_without_automatic_grant(): void
    {
        $account = $this->account();
        $account->update(['merchant_ref' => 'MERCHANT1', 'enabled' => true]);
        $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'expired',
            'payment_source' => 'gateway', 'gateway_account_id' => $account->id, 'checkout_ref' => 'PPORDER1',
            'currency' => 'DKK', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'total_minor' => 12500,
            'idempotency_key' => hash('sha256', 'late-paypal'), 'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => []]);
        $this->reference = $order->public_id;
        $this->orderStatus = 'COMPLETED';
        $this->captureStatus = 'COMPLETED';

        $this->artisan('clubarr:commerce-reconcile')->assertSuccessful();
        $this->artisan('clubarr:commerce-reconcile')->assertSuccessful();

        $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'status' => 'succeeded', 'amount_minor' => 12500]);
        $this->assertDatabaseCount('commerce_payments', 1);
        $this->assertDatabaseHas('commerce_reconciliation_items', ['order_id' => $order->id, 'kind' => 'late_capture', 'review_status' => 'open']);
        $this->assertDatabaseHas('commerce_orders', ['id' => $order->id, 'status' => 'expired']);
        $this->assertDatabaseMissing('commerce_outbox', ['kind' => 'commerce.fulfil']);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
    }

    public function test_sdk_capture_reconciliation_requires_exact_paypal_payment_and_local_ledger(): void
    {
        $account = $this->account();
        $account->update(['merchant_ref' => 'MERCHANT1', 'enabled' => true]);
        $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'pending',
            'payment_source' => 'gateway', 'gateway_account_id' => $account->id, 'checkout_ref' => 'PPORDER1',
            'currency' => 'DKK', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'total_minor' => 12500,
            'idempotency_key' => hash('sha256', 'paypal-sdk-recovery'), 'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => []]);
        $this->reference = $order->public_id;
        $effect = new EffectIntent(str_repeat('a', 64), 'capture-recorded', 'order-'.$order->id);
        $recovery = app(CaptureRecoveryEffects::class);
        $this->orderStatus = 'APPROVED';
        $this->assertFalse($recovery->confirmed($effect));
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->orderStatus = 'COMPLETED';
        $this->captureStatus = 'COMPLETED';
        $this->assertFalse($recovery->confirmed($effect));
        $this->assertSame('paid', app(SettleCheckout::class)->settle($order));
        $this->assertTrue($recovery->confirmed($effect));

        DB::table('commerce_payment_transaction_refs')->where('type', 'paypal_capture')->delete();
        $this->assertFalse($recovery->confirmed($effect));
        $this->assertDatabaseCount('commerce_payments', 1);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/capture'));
    }
}
