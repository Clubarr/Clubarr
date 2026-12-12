<?php

namespace App\Commerce\Orders;

use App\Commerce\Subscriptions\DeletionCancellations;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * R8 local hold: persist the deletion intent before cancellation is attempted.
 * Internal foundation only; no route or automatic finalizer invokes it yet.
 */
final class DeletionHold
{
    public function __construct(private readonly DeletionCancellations $cancellations) {}

    public function pending(User $member): bool
    {
        return DB::table('commerce_deletion_holds')->where('user_id', $member->id)->exists();
    }

    /**
     * Called only after an authorized deletion request. No provider I/O in this transaction.
     * Returns true on a new hold, false on an existing hold. Data is retained.
     */
    public function request(User $member): bool
    {
        return DB::transaction(function () use ($member): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($member->id);
            if ($locked->is_admin) {
                throw new InvalidArgumentException('Cannot hold an admin account for Commerce deletion.');
            }
            $existing = $this->pending($locked);
            if (! $existing && $this->cancellations->settled($locked)) {
                throw new InvalidArgumentException('No open subscription requires a deletion hold.');
            }

            $locked->forceFill([
                'disabled_at' => $locked->disabled_at ?? now(),
                'remember_token' => Str::random(60),
            ])->save();

            if (! $existing) {
                DB::table('commerce_deletion_holds')->insert([
                    'user_id' => $locked->id,
                    'requested_at' => now(),
                ]);
            }
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'))
                    ->where('user_id', $locked->id)->delete();
            }
            $this->cancellations->request($locked);
            if (! $existing) {
                Audit::log('commerce.member.deletion_held', $locked);
            }

            return ! $existing;
        }, 3);
    }
}
