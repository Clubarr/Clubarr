<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Who is sending a message or newsletter to many members, and how far they
 * got. A send claims a lease (a random owner and a time it runs out); every
 * member sent to moves the cursor and renews the lease in one update. A send
 * that loses its lease stops, so two can never send at once. When a send dies
 * (a restart, a crash), its lease runs out and clubarr:resume-sends starts it
 * again from the cursor: at most the one member being sent to at that moment
 * can get it twice; nobody is skipped.
 *
 * The model's table has send_cursor, send_owner and send_lease_until.
 */
final class SendLease
{
    /** Seconds a send may go without progress before it counts as dead. */
    public const LEASE = 300;

    /** Takes the send when nobody holds it; returns the owner token, or null. */
    public static function claim(Model $send): ?string
    {
        $token = Str::random(40);
        $taken = $send->newQuery()->whereKey($send->getKey())
            ->where(fn ($query) => $query->whereNull('send_lease_until')->orWhere('send_lease_until', '<', now()))
            ->update(['send_owner' => $token, 'send_lease_until' => now()->addSeconds(self::LEASE)]);

        return $taken === 1 ? $token : null;
    }

    /**
     * Notes one more member done and renews the lease; $counts are columns to add to.
     * False when the lease was lost: stop sending.
     *
     * @param  array<string, int>  $counts
     */
    public static function advance(Model $send, string $token, int $memberId, array $counts = []): bool
    {
        $values = ['send_cursor' => $memberId, 'send_lease_until' => now()->addSeconds(self::LEASE)];
        foreach ($counts as $column => $add) {
            if ($add !== 0) {
                $values[$column] = $send->getConnection()->raw($send->getConnection()->getQueryGrammar()->wrap($column).' + '.(int) $add);
            }
        }

        return $send->newQuery()->whereKey($send->getKey())->where('send_owner', $token)->update($values) === 1;
    }

    /** Ends the send: sets $done and lets the lease go. False when the lease was lost. */
    public static function finish(Model $send, string $token, array $done): bool
    {
        return $send->newQuery()->whereKey($send->getKey())->where('send_owner', $token)
            ->update($done + ['send_owner' => null, 'send_lease_until' => null]) === 1;
    }
}
