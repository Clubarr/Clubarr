<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\CustomerPortalGateway;
use App\Commerce\Gateways\DisputeActionsGateway;
use App\Commerce\Gateways\DisputeGateway;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\PayPalGateway;
use App\Commerce\Gateways\StripeGateway;
use App\Commerce\Gateways\SubscriptionGateway;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Stripe\ApiRequestor;
use Tests\TestCase;

/** Gateway contract regressions: capabilities match the interfaces, live credentials never reach a provider, PayPal stays on sandbox. */
class GatewayContractTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function test_capabilities_agree_with_the_interfaces_each_adapter_implements(): void
    {
        foreach ([FakeGateway::class, StripeGateway::class, PayPalGateway::class] as $class) {
            $gateway = app($class);
            $caps = $gateway->capabilities();
            $this->assertSame($caps->subscriptions, $gateway instanceof SubscriptionGateway, "{$class} subscriptions");
            $this->assertSame($caps->customerPortal, $gateway instanceof CustomerPortalGateway, "{$class} portal");
            $this->assertTrue(! $gateway instanceof DisputeActionsGateway || $gateway instanceof DisputeGateway, "{$class}: actions need the read side");
        }
    }

    public function test_the_test_gateway_is_unavailable_unless_enabled(): void
    {
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->assertNotContains('fake', app(GatewayRegistry::class)->available());
    }

    public function test_stripe_refuses_live_keys_before_any_request(): void
    {
        $api = new FakeStripeApi;
        ApiRequestor::setHttpClient($api);
        app(SiteSettings::class)->set(['commerce_enabled' => '1']);
        $account = GatewayAccount::query()->forceCreate(['public_id' => (string) Str::ulid(), 'gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_live_51abcdefghijklmnop'], 'webhook_secret' => 'whsec_x1234567890']);
        $stripe = app(StripeGateway::class);
        foreach ([fn () => $stripe->fetchPayment($account, 'cs_test_1'), fn () => $stripe->fetchDispute($account, 'dp_test_1'),
            fn () => $stripe->fetchSubscription($account, 'sub_test_1'), fn () => $stripe->portalUrl($account, 'sub_test_1', 'https://x')] as $call) {
            try {
                $call();
                $this->fail('a live key reached Stripe');
            } catch (RuntimeException) {
            }
        }
        $this->assertSame([], $api->calls());
    }

    public function test_paypal_only_ever_calls_the_sandbox_host(): void
    {
        Http::preventStrayRequests();
        Http::fake(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api-m.sandbox.paypal.com/')
            ? (str_ends_with($r->url(), '/v1/oauth2/token') ? Http::response(['access_token' => 'A', 'expires_in' => 300]) : Http::response(['id' => 'X', 'status' => 'CREATED', 'purchase_units' => []]))
            : Http::response([], 500));
        app(SiteSettings::class)->set(['commerce_enabled' => '1']);
        $account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'P', 'enabled' => true,
            'credentials' => ['client_id' => 'AbCdEf123456_client', 'client_secret' => 'EFgh789_secret_value', 'webhook_id' => '8PT597110X687430LKGECATA'], 'webhook_secret' => null]);
        try {
            app(PayPalGateway::class)->fetchPayment($account, 'X');
        } catch (\Throwable) {
        }
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api-m.sandbox.paypal.com/'));
        Http::assertNotSent(fn (HttpRequest $r) => ! str_starts_with($r->url(), 'https://api-m.sandbox.paypal.com/'));
    }
}
