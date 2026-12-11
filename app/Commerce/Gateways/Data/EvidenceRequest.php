<?php

namespace App\Commerce\Gateways\Data;

use InvalidArgumentException;

/**
 * Text evidence for a dispute (Clubarr-dev #46): typed fields only, bounded, no files yet. Evidence is private:
 * it goes to the provider and never into audit metadata or the outbox.
 */
final readonly class EvidenceRequest
{
    public const MAX = 20_000;

    public function __construct(
        public ?string $productDescription = null,
        public ?string $customerCommunication = null,
        public ?string $accessActivityLog = null,
        public ?string $explanation = null,
    ) {
        $fields = array_filter([$productDescription, $customerCommunication, $accessActivityLog, $explanation], fn ($v) => $v !== null && trim($v) !== '');
        if ($fields === [] || max(array_map('mb_strlen', $fields)) > self::MAX) {
            throw new InvalidArgumentException('Evidence needs at least one text field of at most 20,000 characters.');
        }
    }
}
