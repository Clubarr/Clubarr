<?php

namespace App\Commerce\Disputes;

use App\Commerce\Gateways\Data\DisputeSnapshot;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\DisputeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Support\Outbox;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Gateway side of disputes (Clubarr-dev #46 rev. 2): a provider event only says which dispute changed; the
 * state comes from a fresh fetch and is published as commerce.dispute_changed, keyed by the snapshot's
 * fingerprint (an exact replay publishes nothing, any real change publishes). Ordering, storage, matching
 * and policy belong to the ledger side (ChatGPT). Nothing here touches orders, money or access.
 */
final class DisputeEvents
{
    public const CHANGED = 'commerce.dispute_changed';

    /** Whether the last refresh() published a new snapshot (false: fetched fine, nothing changed). */
    public bool $published = false;

    public function __construct(private readonly GatewayRegistry $gateways, private readonly Outbox $outbox) {}

    public function refresh(GatewayAccount $account, string $providerDisputeRef): DisputeSnapshot
    {
        $gateway = $this->gateways->get($account->gateway);
        if (! $gateway instanceof DisputeGateway) {
            throw new RuntimeException('This gateway does not report disputes.');
        }
        $snapshot = $gateway->fetchDispute($account, $providerDisputeRef);
        if ($snapshot->environment !== $account->environment) {
            throw new RuntimeException('A dispute from another environment never changes this account.');
        }
        $fingerprint = $snapshot->fingerprint($account->id);
        $this->published = DB::transaction(fn () => $this->outbox->add(self::CHANGED, self::CHANGED.':'.$fingerprint, [
            'account' => $account->public_id, 'merchant' => $account->merchant_ref, 'dispute' => $snapshot->providerRef,
            'payment_refs' => array_map(fn (TransactionRef $r) => $r->toArray(), $snapshot->paymentRefs), 'order' => $snapshot->orderReference,
            'status' => $snapshot->status, 'amount_minor' => $snapshot->amount->minor, 'currency' => $snapshot->amount->currency, 'reason' => $snapshot->reason,
            'response_due_at' => $snapshot->responseDueAt?->toIso8601String(), 'provider_updated_at' => $snapshot->providerUpdatedAt?->toIso8601String(),
            'fingerprint' => $fingerprint,
        ]));

        return $snapshot;
    }
}
