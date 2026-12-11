<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\DisputeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Orders\Order;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stripe\ApiRequestor;
use Tests\TestCase;

class AdminDisputeActionsTest extends TestCase
{
    use RefreshDatabase;

    private FakeStripeApi $api;

    private User $admin;

    private int $dispute;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStripeApi;
        ApiRequestor::setHttpClient($this->api);
        config(['clubarr.commerce_sandbox_dispute_actions' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'merchant_ref' => 'acct_test_123']);
        $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'fulfilled',
            'payment_source' => 'gateway', 'gateway_account_id' => $account->id, 'checkout_ref' => 'cs_test_1',
            'paid_at' => now(), 'currency' => 'DKK', 'subtotal_minor' => 4900, 'discount_minor' => 0, 'total_minor' => 4900,
            'billing_snapshot' => [], 'tax_snapshot' => [], 'snapshot' => [], 'idempotency_key' => (string) Str::uuid()]);
        $payment = DB::table('commerce_payments')->insertGetId(['order_id' => $order->id, 'gateway_account_id' => $account->id,
            'provider_payment_ref' => 'cs_test_1', 'status' => 'succeeded', 'amount_minor' => 4900, 'currency' => 'DKK',
            'raw_status' => 'succeeded', 'last_fetched_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->api->dispute = ['evidence_details' => ['due_by' => now()->addDay()->getTimestamp()]];
        $gateway = app(GatewayRegistry::class)->get('stripe');
        $this->assertInstanceOf(DisputeGateway::class, $gateway);
        $snapshot = $gateway->fetchDispute($account, 'dp_test_1');
        foreach ($snapshot->paymentRefs as $ref) {
            DB::table('commerce_payment_transaction_refs')->insert(['payment_id' => $payment, 'gateway_account_id' => $account->id,
                'type' => $ref->type, 'provider_ref' => $ref->ref, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->dispute = DB::table('commerce_disputes')->insertGetId([
            'gateway_account_id' => $account->id, 'provider_dispute_ref' => 'dp_test_1', 'payment_id' => $payment,
            'match_state' => 'matched', 'status' => 'needs_response', 'amount_minor' => 4900, 'currency' => 'DKK',
            'response_due_at' => $snapshot->responseDueAt, 'fingerprint' => $snapshot->fingerprint($account->id),
            'revision' => 1, 'last_fetched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function url(): string
    {
        return '/admin/commerce/reconciliation/disputes/'.$this->dispute.'/action';
    }

    public function test_admin_accept_requires_fresh_auth_and_confirmation_and_never_resends(): void
    {
        $body = ['action' => 'accept', 'revision' => 1, 'confirmed' => true];
        $this->actingAs($this->admin)->postJson($this->url(), $body)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->postJson($this->url(), array_replace($body, ['confirmed' => false]))->assertUnprocessable();
        $this->assertDatabaseCount('commerce_dispute_actions', 0);
        $this->postJson($this->url(), $body)->assertOk()->assertJson(['status' => 'observed', 'providerStatus' => 'lost']);
        $this->postJson($this->url(), $body)->assertStatus(409);
        $this->assertCount(1, array_filter($this->api->calls(), fn ($call) => $call === 'POST /v1/disputes/dp_test_1/close'));
        $this->assertDatabaseHas('commerce_dispute_actions', ['dispute_id' => $this->dispute, 'status' => 'observed', 'action' => 'accept']);
        $this->assertDatabaseCount('commerce_refunds', 0);
        $this->assertDatabaseHas('commerce_outbox', ['kind' => 'commerce.dispute_changed']);
    }

    public function test_private_evidence_is_not_stored_in_action_or_outbox_and_stale_cases_are_refused(): void
    {
        $body = ['action' => 'evidence', 'revision' => 1, 'confirmed' => true, 'explanation' => 'Private proof 12345'];
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->postJson($this->url(), array_replace($body, ['revision' => 2]))->assertStatus(409);
        $this->assertDatabaseCount('commerce_dispute_actions', 0);
        $this->postJson($this->url(), $body)->assertOk()->assertJson(['providerStatus' => 'under_review']);
        $this->assertStringNotContainsString('Private proof 12345', json_encode(DB::table('commerce_dispute_actions')->get()));
        $this->assertStringNotContainsString('Private proof 12345', json_encode(DB::table('commerce_outbox')->get()));
        $this->assertStringNotContainsString('Private proof 12345', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_disabled_feature_and_unprivileged_actor_cannot_send_an_action(): void
    {
        $body = ['action' => 'accept', 'revision' => 1, 'confirmed' => true];
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']))
            ->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->postJson($this->url(), $body)->assertForbidden();
        config(['clubarr.commerce_sandbox_dispute_actions' => false]);
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->postJson($this->url(), $body)->assertNotFound();
        $this->assertDatabaseCount('commerce_dispute_actions', 0);
        $this->assertNull($this->api->first('POST /v1/disputes/dp_test_1/close'));
    }
}
