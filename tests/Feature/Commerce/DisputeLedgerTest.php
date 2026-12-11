<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Disputes\DisputeEvents;
use App\Commerce\Disputes\DisputeLedger;
use App\Commerce\Gateways\Data\DisputeSnapshot;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Membership\Entitlement;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class DisputeLedgerTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox',
            'label' => 'Test', 'enabled' => true, 'merchant_ref' => 'acct_test']);
    }

    private function payload(string $status = 'needs_response', ?string $updated = '2026-12-10T12:00:00+00:00', int $amount = 1000): array
    {
        $snapshot = new DisputeSnapshot('dp_test', $status, Money::of($amount, 'DKK'), 'fraudulent',
            null, $updated === null ? null : Carbon::parse($updated), [new TransactionRef('stripe_charge', 'ch_test')], null, 'sandbox');

        return [
            'account' => $this->account->public_id, 'merchant' => $this->account->merchant_ref,
            'dispute' => $snapshot->providerRef, 'payment_refs' => [['type' => 'stripe_charge', 'ref' => 'ch_test']],
            'order' => null, 'status' => $status, 'amount_minor' => $amount, 'currency' => 'DKK',
            'reason' => 'fraudulent', 'response_due_at' => null, 'provider_updated_at' => $updated,
            'fingerprint' => $snapshot->fingerprint($this->account->id),
        ];
    }

    public function test_unmatched_outbox_event_is_recorded_once_and_reviewed(): void
    {
        $event = $this->payload();
        app(Outbox::class)->add(DisputeEvents::CHANGED, DisputeEvents::CHANGED.':'.$event['fingerprint'], $event);
        app(Outbox::class)->runDue();
        app(DisputeLedger::class)->ingest($event);
        $this->assertDatabaseHas('commerce_outbox', ['kind' => DisputeEvents::CHANGED, 'status' => 'done']);
        $this->assertDatabaseCount('commerce_disputes', 1);
        $this->assertDatabaseHas('commerce_disputes', ['gateway_account_id' => $this->account->id, 'provider_dispute_ref' => 'dp_test',
            'payment_id' => null, 'match_state' => 'unmatched', 'status' => 'needs_response', 'revision' => 1]);
        $this->assertDatabaseCount('commerce_reconciliation_items', 1);
        $this->assertDatabaseHas('commerce_reconciliation_items', ['provider_ref' => 'dp_test', 'finding' => 'unmatched_external', 'review_status' => 'open', 'order_id' => null]);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseCount('member_entitlements', 0);
    }

    public function test_newer_same_status_change_is_retained_and_older_replay_never_rewinds_it(): void
    {
        $ledger = app(DisputeLedger::class);
        $old = $this->payload();
        $ledger->ingest($old);
        $ledger->ingest($this->payload(updated: '2026-12-10T13:00:00+00:00', amount: 1200));
        $ledger->ingest($old);
        $this->assertDatabaseHas('commerce_disputes', ['amount_minor' => 1200, 'revision' => 2]);
        $this->assertDatabaseCount('commerce_reconciliation_items', 1);
    }

    public function test_conflicting_unordered_snapshot_requires_review_without_rewriting_state(): void
    {
        $ledger = app(DisputeLedger::class);
        $ledger->ingest($this->payload('won', null));
        $ledger->ingest($this->payload('lost', null));
        $this->assertDatabaseHas('commerce_disputes', ['status' => 'won', 'match_state' => 'review', 'revision' => 1]);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseCount('member_entitlements', 0);
    }

    private function matchedOrder(): Order
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '1']);
        $end = now()->addDays(10)->startOfSecond();
        $buyer = User::factory()->create(['access_expires_at' => $end->copy()->addDays(30)]);
        $product = Product::query()->forceCreate(['name' => 'Pass', 'kind' => 'access']);
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1000, 'tax_mode' => 'none', 'access_days' => 30]);
        $order = Order::query()->create([
            'user_id' => $buyer->id, 'status' => 'fulfilled', 'payment_source' => 'gateway', 'paid_at' => now(), 'fulfilled_at' => now(),
            'currency' => 'DKK', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'total_minor' => 1000,
            'gateway_account_id' => $this->account->id, 'checkout_ref' => 'cs_test', 'idempotency_key' => (string) Str::uuid(),
            'snapshot' => $price->snapshot(), 'billing_snapshot' => [], 'tax_snapshot' => [],
        ]);
        $item = $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1,
            'unit_minor' => 1000, 'kind' => 'access', 'fulfilment_status' => 'fulfilled']);
        Entitlement::query()->create(['user_id' => $buyer->id, 'source' => 'legacy', 'source_ref' => (string) $buyer->id,
            'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => $end]);
        Entitlement::query()->create(['user_id' => $buyer->id, 'source' => 'order', 'source_ref' => (string) $item->id,
            'status' => 'active', 'starts_at' => now()->subSecond(), 'ends_at' => $end->copy()->addDays(30)]);
        $payment = DB::table('commerce_payments')->insertGetId(['order_id' => $order->id, 'gateway_account_id' => $this->account->id,
            'provider_payment_ref' => 'cs_test', 'status' => 'succeeded', 'amount_minor' => 1000, 'currency' => 'DKK',
            'raw_status' => 'succeeded', 'last_fetched_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('commerce_payment_transaction_refs')->insert(['payment_id' => $payment, 'gateway_account_id' => $this->account->id,
            'type' => 'stripe_charge', 'provider_ref' => 'ch_test', 'created_at' => now(), 'updated_at' => now()]);

        return $order;
    }

    private function observe(string $status, string $updated): void
    {
        app(DisputeLedger::class)->ingest($this->payload($status, $updated));
        app(Outbox::class)->runDue();
    }

    public function test_open_then_won_dispute_preserves_access_and_restores_only_the_recorded_order_status(): void
    {
        $order = $this->matchedOrder();
        $before = $order->buyer->access_expires_at;
        $this->observe('needs_response', '2026-12-10T12:00:00+00:00');
        $this->assertSame('disputed', $order->fresh()->status);
        $this->assertTrue($order->buyer->fresh()->access_expires_at->eq($before));
        $this->observe('won', '2026-12-10T13:00:00+00:00');
        $this->assertSame('fulfilled', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_payments', ['status' => 'succeeded']);
        $this->assertDatabaseCount('commerce_refunds', 0);
    }

    public function test_full_lost_dispute_reverses_only_a_simple_linked_grant_when_opted_in(): void
    {
        config(['clubarr.commerce_sandbox_dispute_access' => true]);
        $order = $this->matchedOrder();
        $legacy = Entitlement::query()->where('source', 'legacy')->sole();
        $this->observe('needs_response', '2026-12-10T12:00:00+00:00');
        $this->observe('lost', '2026-12-10T13:00:00+00:00');
        $this->assertSame('disputed', $order->fresh()->status);
        $this->assertTrue($order->buyer->fresh()->access_expires_at->eq($legacy->ends_at));
        $this->assertDatabaseHas('member_entitlements', ['source' => 'order', 'status' => 'revoked', 'ended_reason' => 'verified_lost_dispute']);
        $this->assertDatabaseHas('member_entitlements', ['source' => 'legacy', 'status' => 'active']);
        $this->assertDatabaseCount('commerce_refunds', 0);
        $this->assertDatabaseCount('commerce_invoices', 0);
        $this->assertDatabaseHas('commerce_payments', ['status' => 'succeeded']);
    }

    public function test_lost_dispute_with_manual_access_change_stays_in_review(): void
    {
        config(['clubarr.commerce_sandbox_dispute_access' => true]);
        $order = $this->matchedOrder();
        $manual = now()->addDays(100)->startOfSecond();
        $order->buyer->forceFill(['access_expires_at' => $manual])->save();
        $this->observe('lost', '2026-12-10T13:00:00+00:00');
        $this->assertTrue($order->buyer->fresh()->access_expires_at->eq($manual));
        $this->assertDatabaseHas('member_entitlements', ['source' => 'order', 'status' => 'active']);
        $this->assertDatabaseHas('commerce_reconciliation_items', ['kind' => 'dispute_access', 'review_status' => 'open']);
    }

    public function test_wrong_merchant_is_not_attached_or_stored(): void
    {
        $event = $this->payload();
        $event['merchant'] = 'another_merchant';
        $this->expectException(InvalidArgumentException::class);
        try {
            app(DisputeLedger::class)->ingest($event);
        } finally {
            $this->assertDatabaseCount('commerce_disputes', 0);
        }
    }
}
