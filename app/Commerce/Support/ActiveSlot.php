<?php

namespace App\Commerce\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Portable single-active-row helper (§4.7).
 * The caller supplies one row, identified by its primary key, in a table whose
 * scoped unique index ends in nullable active_slot. Status transitions and
 * the claim/release must share the caller's transaction.
 */
final class ActiveSlot
{
    public static function claim(Builder $row): bool
    {
        try {
            // A nested transaction creates a savepoint so PostgreSQL can
            // recover from a conflicting unique key without aborting the caller.
            return $row->getConnection()->transaction(fn () => (clone $row)->whereNull('active_slot')->update(['active_slot' => 1]) === 1);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    public static function release(Builder $row): bool
    {
        return (clone $row)->where('active_slot', 1)->update(['active_slot' => null]) === 1;
    }
}
