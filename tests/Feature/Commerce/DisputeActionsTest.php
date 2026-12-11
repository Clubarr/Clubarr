<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\Data\EvidenceRequest;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Stripe\ApiRequestor;
use Tests\TestCase;

/** Provider dispute actions (Clubarr-dev #46): opt-in, deadline and state checks, idempotency keys, fresh state afterwards, fail closed. */
class DisputeActionsTest extends TestCase
{
    use RefreshDatabase;

    private FakeStripeApi $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStripeApi;
        ApiRequestor::setHttpClient($this->api);
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function stripe(): GatewayAccount
    {
        return GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'webhook_secret' => 'whsec_x1234567890', 'merchant_ref' => 'acct_test_123']);
    }

    public function test_stripe_evidence_is_submitted_once_with_its_key_and_the_fresh_state_returned(): void
    {
        $this->api->dispute = ['evidence_details' => ['due_by' => now()->addDays(5)->getTimestamp()]];
        $after = app(GatewayRegistry::class)->get('stripe')->submitEvidence($this->stripe(), 'dp_test_1', new EvidenceRequest(explanation: 'The member used the service.'), 'evidence-1');
        $sent = $this->api->first('POST /v1/disputes/dp_test_1');
        $this->assertContains($sent['params']['submit'], [true, 'true'], 'submitted, not saved as a draft');
        $this->assertSame(['uncategorized_text' => 'The member used the service.'], $sent['params']['evidence']);
        $this->assertContains('Idempotency-Key: evidence-1', $sent['headers']);
        $this->assertSame('under_review', $after->status);
    }

    public function test_stripe_accept_closes_and_refuses_a_dispute_past_its_deadline_or_already_answered(): void
    {
        $account = $this->stripe();
        $this->api->dispute = ['evidence_details' => ['due_by' => now()->subDay()->getTimestamp()]];
        try {
            app(GatewayRegistry::class)->get('stripe')->acceptDispute($account, 'dp_test_1', 'accept-1');
            $this->fail('accepted after the deadline');
        } catch (RuntimeException) {
        }
        $this->assertNull($this->api->first('POST /v1/disputes/dp_test_1/close'));

        $this->api->dispute = ['status' => 'under_review', 'evidence_details' => ['due_by' => now()->addDay()->getTimestamp()]];
        $this->expectException(RuntimeException::class);
        app(GatewayRegistry::class)->get('stripe')->acceptDispute($account, 'dp_test_1', 'accept-2');
    }

    public function test_stripe_accept_returns_the_fetched_outcome(): void
    {
        $this->api->dispute = ['evidence_details' => ['due_by' => now()->addDays(3)->getTimestamp()]];
        $this->assertSame('lost', app(GatewayRegistry::class)->get('stripe')->acceptDispute($this->stripe(), 'dp_test_1', 'accept-3')->status);
    }

    public function test_paypal_actions_use_request_ids_and_fail_closed_on_an_ambiguous_answer(): void
    {
        $status = 'WAITING_FOR_SELLER_RESPONSE';
        $answer = 200;
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) use (&$status, &$answer) {
            return match (true) {
                str_ends_with($r->url(), '/v1/oauth2/token') => Http::response(['access_token' => 'A21', 'expires_in' => 32400]),
                str_ends_with($r->url(), '/accept-claim') => Http::response(['links' => []], $answer),
                str_ends_with($r->url(), '/v1/customer/disputes/PP-D-1') => Http::response(['dispute_id' => 'PP-D-1', 'status' => $status,
                    'dispute_amount' => ['currency_code' => 'DKK', 'value' => '49.00'], 'seller_response_due_date' => now()->addDays(4)->toIso8601String()]),
                default => Http::response([], 500),
            };
        });
        $account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'P', 'enabled' => true,
            'credentials' => ['client_id' => 'AbCdEf123456_client', 'client_secret' => 'EFgh789_secret_value', 'webhook_id' => '8PT597110X687430LKGECATA'], 'webhook_secret' => null]);
        $paypal = app(GatewayRegistry::class)->get('paypal');
        $paypal->acceptDispute($account, 'PP-D-1', 'accept-pp-1');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/accept-claim') && $r->header('PayPal-Request-Id') === ['accept-pp-1']);

        $answer = 503;
        try {
            $paypal->acceptDispute($account, 'PP-D-1', 'accept-pp-2');
            $this->fail('an ambiguous answer was treated as done');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('fetch the dispute', $e->getMessage());
        }
    }

    public function test_evidence_requests_are_bounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new EvidenceRequest(explanation: str_repeat('x', EvidenceRequest::MAX + 1));
    }
}
