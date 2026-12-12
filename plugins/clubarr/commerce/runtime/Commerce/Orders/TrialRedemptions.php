<?php

namespace App\Commerce\Orders;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** R7. The caller must verify trial activation with the provider before recording it. */
final class TrialRedemptions
{
    public function available(User $member, int $lineId): bool
    {
        return ! DB::table('commerce_trial_redemptions')->where('user_id', $member->id)->where('product_line_id', $lineId)->exists();
    }

    /** Internal service only; do not invoke from a checkout request or an unverified webhook. */
    public function recordVerifiedTrial(Order $order): void
    {
        $line = $order->snapshot['product']['product_line_id'] ?? null;
        $days = $order->snapshot['price']['trial_days'] ?? null;
        if ($order->user_id === null || $order->payment_source !== 'gateway'
            || ($order->snapshot['product']['kind'] ?? null) !== 'subscription'
            || ! is_int($line) || $line < 1 || ! is_int($days) || $days < 1) {
            throw new InvalidArgumentException('This order is not eligible for a trial redemption.');
        }

        DB::transaction(function () use ($order, $line): void {
            $member = User::query()->lockForUpdate()->findOrFail($order->user_id);
            $previous = DB::table('commerce_trial_redemptions')->where('user_id', $member->id)->where('product_line_id', $line)->first();
            if ($previous !== null) {
                if ((int) $previous->order_id === $order->id) {
                    return;
                }
                throw new InvalidArgumentException('A trial has already been redeemed for this product line.');
            }
            DB::table('commerce_trial_redemptions')->insert([
                'user_id' => $member->id, 'product_line_id' => $line, 'order_id' => $order->id, 'redeemed_at' => now(),
            ]);
        }, 3);
    }
}
