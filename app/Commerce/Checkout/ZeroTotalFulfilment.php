<?php

namespace App\Commerce\Checkout;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Membership\FulfilAccessOrder;
use App\Commerce\Orders\CheckoutOrders;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\Promotions;
use App\Commerce\Security\CheckoutAbuse;
use App\Commerce\Support\DomainEvents;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** R6: an explicit internal claim, with no gateway call or paid-order transition. */
final class ZeroTotalFulfilment
{
    /** @param array<string, string> $accepted */
    public function claim(User $buyer, string $priceId, array $accepted, string $requestKey, string $promotionCode, ?string $ip = null): Order
    {
        if (! config('clubarr.commerce_zero_total') || ! app(CheckoutAbuse::class)->allow($buyer, $ip)) {
            throw new InvalidArgumentException('Zero-total claims are unavailable.');
        }

        return DB::transaction(function () use ($buyer, $priceId, $accepted, $requestKey, $promotionCode, $ip): Order {
            $order = app(CheckoutOrders::class)->createZeroTotal($buyer, $priceId, $accepted, $requestKey, $ip, $promotionCode);
            if ($order->status === 'fulfilled_without_payment') {
                return $order;
            }
            $item = $order->items()->lockForUpdate()->sole();
            $capacity = app(CapacityReservations::class);
            if (! $capacity->reserve($item, now()->addMinutes(15)) || ! $capacity->convert($item)) {
                throw new InvalidArgumentException('This product is sold out.');
            }

            $member = User::query()->lockForUpdate()->findOrFail($buyer->id);
            $order->setRelation('buyer', $member);
            $item->setRelation('order', $order);
            app(FulfilAccessOrder::class)->fulfilZeroTotal($item);
            app(Promotions::class)->redeem($order);
            $item->update(['fulfilment_status' => 'fulfilled', 'fulfilment_error' => null, 'attempts' => 1]);
            $order->update(['status' => 'fulfilled_without_payment', 'fulfilled_at' => now()]);
            app(DomainEvents::class)->record('commerce.zero_total_fulfilled', $order, [
                'order' => $order->public_id, 'order_item' => $item->id, 'status' => $order->status, 'amount_minor' => 0, 'currency' => $order->currency,
            ]);

            return $order;
        }, 3);
    }
}
