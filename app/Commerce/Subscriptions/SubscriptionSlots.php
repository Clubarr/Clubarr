<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Orders\Order;
use App\Commerce\Support\ActiveSlot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Reserves the member's product-line slot before any provider subscription is created. */
final class SubscriptionSlots
{
    /** Internal checkout service; does not contact a gateway or grant access. */
    public function reserve(Order $candidate): Subscription
    {
        return DB::transaction(function () use ($candidate): Subscription {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            if ($enabled !== '1' || $candidate->user_id === null) {
                throw new InvalidArgumentException('Subscription checkout is unavailable.');
            }
            $member = User::query()->lockForUpdate()->findOrFail($candidate->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($candidate->id);
            $lineId = $order->snapshot['product']['product_line_id'] ?? null;
            $account = $order->gatewayAccount;
            if ($order->user_id !== $member->id || $member->is_admin || $member->disabled_at !== null
                || $member->email_verified_at === null || $order->legal_hold
                || ! in_array($order->status, ['pending', 'requires_action'], true)
                || $order->expires_at === null || $order->expires_at->isPast()
                || $order->payment_source !== 'gateway' || $account === null || ! $account->enabled
                || $account->environment !== 'sandbox' || ($order->snapshot['product']['kind'] ?? null) !== 'subscription'
                || ! is_int($lineId) || $lineId < 1) {
                throw new InvalidArgumentException('This order cannot reserve a subscription slot.');
            }

            $items = $order->items()->lockForUpdate()->get();
            if ($items->count() !== 1) {
                throw new InvalidArgumentException('A subscription requires a single order item.');
            }
            $item = $items->firstOrFail();
            $price = $item->price;
            if ($item->kind !== 'subscription' || $item->quantity !== 1
                || $price->product_id !== $item->product_id || $price->currency !== $order->currency
                || $item->product->product_line_id !== $lineId
                || ($order->snapshot['price']['public_id'] ?? null) !== $price->public_id
                || ($order->snapshot['price']['interval'] ?? null) === null) {
                throw new InvalidArgumentException('The subscription purchase facts do not match.');
            }

            // Serialize retries with the buyer and order locks. Do not silently adopt
            // an older unreserved or inconsistent row created outside this checkout path.
            $existing = Subscription::query()->where('order_id', $order->id)->lockForUpdate()->get();
            if ($existing->isNotEmpty()) {
                $subscription = $existing->firstOrFail();
                if ($existing->count() !== 1 || $subscription->active_slot !== 1
                    || $subscription->user_id !== $member->id || $subscription->product_line_id !== $lineId
                    || $subscription->price_id !== $price->id || $subscription->gateway_account_id !== $account->id
                    || $subscription->status !== 'pending') {
                    throw new InvalidArgumentException('The subscription requires reconciliation.');
                }

                return $subscription;
            }

            $subscription = Subscription::query()->create([
                'user_id' => $member->id, 'order_id' => $order->id, 'price_id' => $price->id,
                'product_line_id' => $lineId, 'gateway_account_id' => $account->id, 'status' => 'pending',
            ]);
            if (! ActiveSlot::claim(DB::table('commerce_subscriptions')->where('id', $subscription->id))) {
                // Roll back the losing row as well as the attempted slot claim.
                throw new InvalidArgumentException('An active or pending subscription already holds this product line.');
            }

            return $subscription->refresh();
        }, 3);
    }
}
