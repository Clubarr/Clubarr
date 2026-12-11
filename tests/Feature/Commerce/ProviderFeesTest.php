<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Stripe\ApiRequestor;
use Tests\TestCase;

/** Provider fees on a fresh fetch (revision 4 §4.9 commerce_fees source): reported when the provider gives one, never inferred. */
class ProviderFeesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function test_stripe_reports_the_balance_transaction_fee_only_for_a_paid_session(): void
    {
        $api = new FakeStripeApi;
        ApiRequestor::setHttpClient($api);
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'webhook_secret' => 'whsec_x1234567890', 'merchant_ref' => 'acct_test_123']);
        $stripe = app(GatewayRegistry::class)->get('stripe');

        $api->session = ['payment_status' => 'unpaid', 'status' => 'open'];
        $this->assertNull($stripe->fetchPayment($account, 'cs_test_1')->fee);
        $this->assertNotContains('GET /v1/payment_intents/pi_1', $api->calls(), 'no extra call before payment');

        $api->session = ['payment_status' => 'paid', 'status' => 'complete'];
        $paid = $stripe->fetchPayment($account, 'cs_test_1');
        $this->assertSame([412, 'DKK'], [$paid->fee?->minor, $paid->fee?->currency]);

        $api->balanceTransaction = ['id' => 'txn_2', 'object' => 'balance_transaction', 'fee' => 55, 'currency' => 'eur']; // settles in another currency
        $this->assertSame([55, 'EUR'], [$stripe->fetchPayment($account, 'cs_test_1')->fee?->minor, $stripe->fetchPayment($account, 'cs_test_1')->fee?->currency]);

        $api->balanceTransaction = []; // not settled yet
        $this->assertNull($stripe->fetchPayment($account, 'cs_test_1')->fee);
        $this->assertSame('succeeded', $stripe->fetchPayment($account, 'cs_test_1')->status, 'a missing fee never blocks settlement');
    }

    public function test_paypal_reports_the_capture_fee_and_nothing_when_absent(): void
    {
        $account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'P', 'enabled' => true,
            'credentials' => ['client_id' => 'AbCdEf123456_client', 'client_secret' => 'EFgh789_secret_value', 'webhook_id' => '8PT597110X687430LKGECATA'], 'webhook_secret' => null]);
        $breakdown = ['paypal_fee' => ['currency_code' => 'DKK', 'value' => '4.25'], 'net_amount' => ['currency_code' => 'DKK', 'value' => '120.75']];
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) use (&$breakdown) {
            $capture = ['id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'DKK', 'value' => '125.00']] + ($breakdown === null ? [] : ['seller_receivable_breakdown' => $breakdown]);

            return match (true) {
                str_ends_with($r->url(), '/v1/oauth2/token') => Http::response(['access_token' => 'A21', 'expires_in' => 32400]),
                str_contains($r->url(), '/v2/checkout/orders/PPORDER1') => Http::response(['id' => 'PPORDER1', 'status' => 'COMPLETED',
                    'purchase_units' => [['reference_id' => 'ref', 'amount' => ['currency_code' => 'DKK', 'value' => '125.00'], 'payments' => ['captures' => [$capture]]]]]),
                default => Http::response([], 500),
            };
        });
        $paypal = app(GatewayRegistry::class)->get('paypal');
        $this->assertSame([425, 'DKK'], [$paypal->fetchPayment($account, 'PPORDER1')->fee?->minor, $paypal->fetchPayment($account, 'PPORDER1')->fee?->currency]);
        $breakdown = null;
        $this->assertNull($paypal->fetchPayment($account, 'PPORDER1')->fee);
    }
}
