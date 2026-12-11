<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Disputes\DisputeEvents;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\WebhookEvent;
use App\Commerce\Support\OutboxItem;
use App\Jobs\ProcessCommerceWebhook;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Stripe\ApiRequestor;
use Tests\TestCase;

/** Disputes, gateway side (Clubarr-dev #46 rev. 2): fresh fetches, normalised snapshots, typed refs, fingerprint-deduped events. */
class DisputeGatewayTest extends TestCase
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

    private function paypal(array &$dispute): GatewayAccount
    {
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) use (&$dispute) {
            return match (true) {
                str_ends_with($r->url(), '/v1/oauth2/token') => Http::response(['access_token' => 'A21', 'expires_in' => 32400]),
                str_ends_with($r->url(), '/v1/customer/disputes/PP-D-1') => Http::response($dispute),
                default => Http::response([], 500),
            };
        });

        return GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'P', 'enabled' => true,
            'credentials' => ['client_id' => 'AbCdEf123456_client', 'client_secret' => 'EFgh789_secret_value', 'webhook_id' => '8PT597110X687430LKGECATA'], 'webhook_secret' => null]);
    }

    public function test_stripe_disputes_are_normalised_with_typed_payment_refs(): void
    {
        $account = $this->stripe();
        $d = app(GatewayRegistry::class)->get('stripe')->fetchDispute($account, 'dp_test_1');
        $this->assertSame(['dp_test_1', 'needs_response', 4_900, 'DKK', 'fraudulent', 'sandbox'], [$d->providerRef, $d->status, $d->amount->minor, $d->amount->currency, $d->reason, $d->environment]);
        $this->assertSame([['stripe_charge', 'ch_1'], ['stripe_payment_intent', 'pi_1']], array_map(fn ($r) => [$r->type, $r->ref], $d->paymentRefs));
        $this->assertNotNull($d->responseDueAt);

        foreach (['warning_needs_response' => 'needs_response', 'under_review' => 'under_review', 'won' => 'won', 'lost' => 'lost', 'warning_closed' => 'closed', 'something_new' => 'unknown'] as $stripe => $ours) {
            $this->api->dispute = ['status' => $stripe];
            $this->assertSame($ours, app(GatewayRegistry::class)->get('stripe')->fetchDispute($account, 'dp_test_1')->status, $stripe);
        }
    }

    public function test_paypal_disputes_map_outcomes_and_never_guess(): void
    {
        $dispute = ['dispute_id' => 'PP-D-1', 'status' => 'WAITING_FOR_SELLER_RESPONSE', 'reason' => 'MERCHANDISE_OR_SERVICE_NOT_RECEIVED',
            'dispute_amount' => ['currency_code' => 'DKK', 'value' => '49.00'], 'seller_response_due_date' => '2027-01-10T10:00:00Z', 'update_time' => '2027-01-01T10:00:00Z',
            'disputed_transactions' => [['seller_transaction_id' => 'CAP1']]];
        $account = $this->paypal($dispute);
        $paypal = app(GatewayRegistry::class)->get('paypal');
        $d = $paypal->fetchDispute($account, 'PP-D-1');
        $this->assertSame(['needs_response', 4_900, [['paypal_capture', 'CAP1']], '2027-01-01T10:00:00+00:00'],
            [$d->status, $d->amount->minor, array_map(fn ($r) => [$r->type, $r->ref], $d->paymentRefs), $d->providerUpdatedAt?->toIso8601String()]);
        foreach ([['UNDER_REVIEW', null, 'under_review'], ['RESOLVED', 'RESOLVED_SELLER_FAVOUR', 'won'], ['RESOLVED', 'RESOLVED_BUYER_FAVOUR', 'lost'],
            ['RESOLVED', 'CANCELED_BY_BUYER', 'closed'], ['RESOLVED', 'SOMETHING_ELSE', 'unknown'], ['NEW_STATE', null, 'unknown']] as [$status, $outcome, $ours]) {
            $dispute = ['status' => $status, 'dispute_outcome' => $outcome === null ? null : ['outcome_code' => $outcome]] + $dispute;
            $this->assertSame($ours, $paypal->fetchDispute($account, 'PP-D-1')->status, "{$status}/{$outcome}");
        }
    }

    public function test_a_dispute_webhook_publishes_the_fresh_state_once_per_distinct_snapshot(): void
    {
        $account = $this->stripe();
        $event = fn (string $id) => WebhookEvent::query()->forceCreate(['gateway_account_id' => $account->id, 'provider_event_id' => $id, 'type' => 'charge.dispute.updated',
            'payload' => ['data' => ['object' => ['id' => 'dp_test_1', 'object' => 'dispute', 'status' => 'won']]], 'signature_ok' => true, 'status' => 'received', 'received_at' => now()]);
        ProcessCommerceWebhook::dispatchSync($event('evt_1')->id);
        ProcessCommerceWebhook::dispatchSync($event('evt_2')->id); // a duplicate delivery of the same state
        $published = OutboxItem::query()->where('kind', DisputeEvents::CHANGED)->get();
        $this->assertCount(1, $published);
        $p = $published[0]->payload;
        $this->assertSame(['needs_response', 4_900, 'DKK', 'acct_test_123', ['type' => 'stripe_charge', 'ref' => 'ch_1']], [$p['status'], $p['amount_minor'], $p['currency'], $p['merchant'], $p['payment_refs'][0]],
            'the fresh fetch decides, not the payload');
        $this->assertSame(64, strlen($p['fingerprint']));

        $this->api->dispute = ['amount' => 2_000]; // same status, a different amount: meaningful
        ProcessCommerceWebhook::dispatchSync($event('evt_3')->id);
        $this->assertSame(2, OutboxItem::query()->where('kind', DisputeEvents::CHANGED)->count());
    }

    public function test_live_mode_disputes_are_refused_and_nothing_is_published(): void
    {
        $account = $this->stripe();
        $this->api->dispute = ['livemode' => true];
        $e = WebhookEvent::query()->forceCreate(['gateway_account_id' => $account->id, 'provider_event_id' => 'evt_l', 'type' => 'charge.dispute.created',
            'payload' => ['data' => ['object' => ['id' => 'dp_test_1', 'object' => 'dispute']]], 'signature_ok' => true, 'status' => 'received', 'received_at' => now()]);
        ProcessCommerceWebhook::dispatchSync($e->id);
        $this->assertSame('failed', $e->fresh()->status);
        $this->assertSame(0, OutboxItem::query()->where('kind', DisputeEvents::CHANGED)->count());
    }

    public function test_paid_sessions_carry_typed_transaction_refs_from_the_fresh_fetch(): void
    {
        $account = $this->stripe();
        $this->api->session = ['payment_status' => 'paid', 'status' => 'complete'];
        $refs = app(GatewayRegistry::class)->get('stripe')->fetchPayment($account, 'cs_test_1')->transactionRefs;
        $this->assertSame([['stripe_payment_intent', 'pi_1'], ['stripe_charge', 'ch_1']], array_map(fn ($r) => [$r->type, $r->ref], $refs));
    }
}
