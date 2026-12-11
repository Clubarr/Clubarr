<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Disputes\DisputeEvents;
use App\Commerce\Disputes\DisputeLedger;
use App\Commerce\Gateways\Data\DisputeSnapshot;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
