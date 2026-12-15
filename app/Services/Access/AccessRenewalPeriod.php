<?php

namespace App\Services\Access;

use InvalidArgumentException;

/** UTC interval arithmetic only; this does not authorize or perform renewals. */
final class AccessRenewalPeriod
{
    /** @return array{start: int, end: int} */
    public function following(?int $previousEnd, int $effectiveAt, int $durationSeconds): array
    {
        if ($previousEnd === null || $previousEnd < 1 || $effectiveAt < 1 || $durationSeconds < 1) {
            throw new InvalidArgumentException('Renewal requires a finite valid period and positive duration.');
        }

        $start = max($previousEnd, $effectiveAt);
        if ($durationSeconds > PHP_INT_MAX - $start) {
            throw new InvalidArgumentException('Renewal period exceeds the supported timestamp range.');
        }

        return ['start' => $start, 'end' => $start + $durationSeconds];
    }
}
