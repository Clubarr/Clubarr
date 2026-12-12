<?php

namespace App\Commerce\Gateways\Data;

use App\Commerce\Support\Money;
use Carbon\CarbonInterface;

/**
 * A dispute's authoritative state from a fresh provider fetch, normalised (Clubarr-dev #46 rev. 2).
 * status: needs_response|under_review|won|lost|closed|unknown; "unknown" means review, never a guess.
 * A status proves nothing financial (no refund, fee, withdrawal or reinstatement).
 */
final readonly class DisputeSnapshot
{
    public const STATUSES = ['needs_response', 'under_review', 'won', 'lost', 'closed', 'unknown'];

    /** @param list<TransactionRef> $paymentRefs */
    public function __construct(
        public string $providerRef,
        public string $status,
        public Money $amount,
        public ?string $reason,
        public ?CarbonInterface $responseDueAt,
        public ?CarbonInterface $providerUpdatedAt,
        public array $paymentRefs,
        public ?string $orderReference,
        public string $environment,
    ) {}

    /** Canonical identity of everything normalised: an exact replay has the same fingerprint, any real change a new one. */
    public function fingerprint(int $accountId): string
    {
        return hash('sha256', json_encode([$accountId, $this->providerRef, $this->status, $this->amount->minor, $this->amount->currency, $this->reason,
            $this->responseDueAt?->getTimestamp(), $this->providerUpdatedAt?->getTimestamp(), array_map(fn (TransactionRef $r) => $r->toArray(), $this->paymentRefs),
            $this->orderReference, $this->environment], JSON_THROW_ON_ERROR));
    }
}
