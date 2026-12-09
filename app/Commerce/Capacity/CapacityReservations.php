<?php

namespace App\Commerce\Capacity;

use App\Commerce\Catalogue\Product;
use App\Commerce\Orders\OrderItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * C7 capacity foundation. No payment verification or fulfilment is performed here.
 * Checkout calls reserve in the order transaction; verified fulfilment must call
 * convert inside its own transaction before granting access. False means no capacity.
 */
final class CapacityReservations
{
    /** No new limits unless the optional feature is explicitly enabled. */
    public function setLimit(Product $product, int $capacity): void
    {
        if (! config('clubarr.commerce_capacity') || $capacity < 0 || $capacity > 2_147_483_647) {
            throw new InvalidArgumentException('Capacity management is disabled or the limit is invalid.');
        }

        DB::transaction(function () use ($product, $capacity): void {
            Product::query()->lockForUpdate()->findOrFail($product->id);
            $row = $this->capacity($product->id)->lockForUpdate()->first();
            if ($row === null) {
                // Introducing a limit on existing purchases requires a reconciled baseline, not a guess.
                if (OrderItem::query()->where('product_id', $product->id)->exists()) {
                    throw new InvalidArgumentException('Capacity must be reconciled before limiting a product with orders.');
                }
                $this->capacity($product->id)->insert(['product_id' => $product->id, 'capacity' => $capacity,
                    'used' => 0, 'reserved' => 0, 'created_at' => now(), 'updated_at' => now()]);

                return;
            }
            if ($capacity < (int) $row->used + (int) $row->reserved) {
                throw new InvalidArgumentException('Capacity cannot be lower than committed and reserved units.');
            }
            $this->capacity($product->id)->update(['capacity' => $capacity, 'updated_at' => now()]);
        }, 3);
    }

    public function reserve(OrderItem $item, CarbonInterface $expiresAt): bool
    {
        if ($expiresAt->lte(now())) {
            throw new InvalidArgumentException('Reservation expiry must be in the future.');
        }

        return DB::transaction(function () use ($item, $expiresAt): bool {
            $item = $this->lockItem($item);
            if ($this->capacity($item->product_id)->lockForUpdate()->first() === null) {
                return true; // unlimited; existing limits are enforced even when configuration is disabled
            }
            $reservation = $this->reservation($item)->lockForUpdate()->first();
            if ($reservation !== null) {
                // A released checkout cannot reopen itself; only verified settlement can reacquire.
                return in_array($reservation->status, ['reserved', 'converted'], true);
            }
            if (! $this->take($item, 'reserved')) {
                return false;
            }
            $this->reservation($item)->insert([
                'order_item_id' => $item->id, 'product_id' => $item->product_id, 'quantity' => $item->quantity,
                'status' => 'reserved', 'expires_at' => $expiresAt, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return true;
        }, 3);
    }

    /**
     * Trusted verified fulfilment caller only. A late settlement must obtain a
     * free unit again, or return false so the caller can enter capacity_review.
     */
    public function convert(OrderItem $item): bool
    {
        return DB::transaction(function () use ($item): bool {
            $item = $this->lockItem($item);
            if ($this->capacity($item->product_id)->lockForUpdate()->first() === null) {
                return true;
            }
            $reservation = $this->reservation($item)->lockForUpdate()->first();
            if ($reservation?->status === 'converted') {
                return true;
            }
            if ($reservation?->status === 'reserved') {
                $changed = $this->capacity($item->product_id)->where('reserved', '>=', $item->quantity)->update([
                    'reserved' => DB::raw('reserved - '.(int) $item->quantity),
                    'used' => DB::raw('used + '.(int) $item->quantity),
                    'updated_at' => now(),
                ]);
                if ($changed !== 1) {
                    throw new LogicException('Capacity reservation counters are inconsistent.');
                }
            } elseif (! $this->take($item, 'used')) {
                return false;
            }
            if ($reservation === null) {
                $this->reservation($item)->insert(['order_item_id' => $item->id, 'product_id' => $item->product_id,
                    'quantity' => $item->quantity, 'status' => 'converted', 'expires_at' => null, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $this->reservation($item)->update(['status' => 'converted', 'updated_at' => now()]);
            }

            return true;
        }, 3);
    }

    /** Caller must have confirmed the checkout failed or was abandoned. */
    public function release(OrderItem $item): bool
    {
        return $this->endReservation($item, false);
    }

    /** The scheduler may call this after the reservation deadline (including gateway margin). */
    public function expire(OrderItem $item): bool
    {
        return $this->endReservation($item, true);
    }

    private function endReservation(OrderItem $item, bool $expired): bool
    {
        return DB::transaction(function () use ($item, $expired): bool {
            $item = $this->lockItem($item);
            $this->capacity($item->product_id)->lockForUpdate()->first();
            $query = $this->reservation($item)->where('status', 'reserved');
            if ($expired) {
                $query->where('expires_at', '<=', now());
            }
            if ($query->lockForUpdate()->first() === null) {
                return false;
            }
            $changed = $this->capacity($item->product_id)->where('reserved', '>=', $item->quantity)->update([
                'reserved' => DB::raw('reserved - '.(int) $item->quantity), 'updated_at' => now(),
            ]);
            if ($changed !== 1) {
                throw new LogicException('Capacity reservation counters are inconsistent.');
            }
            $this->reservation($item)->update(['status' => $expired ? 'expired' : 'released', 'updated_at' => now()]);

            return true;
        }, 3);
    }

    /** Conditional update is the final guard against overselling, regardless of competing callers. */
    private function take(OrderItem $item, string $counter): bool
    {
        $quantity = $item->quantity;
        if ($quantity < 1) {
            throw new LogicException('Invalid stored order quantity.');
        }

        return $this->capacity($item->product_id)
            ->whereRaw('used + reserved + ? <= capacity', [$quantity])
            ->update([$counter => DB::raw($counter.' + '.(int) $quantity), 'updated_at' => now()]) === 1;
    }

    private function lockItem(OrderItem $item): OrderItem
    {
        Product::query()->lockForUpdate()->findOrFail($item->product_id);
        $fresh = OrderItem::query()->lockForUpdate()->findOrFail($item->id);
        if ($fresh->product_id !== $item->product_id) {
            throw new LogicException('Order item product changed unexpectedly.');
        }

        return $fresh;
    }

    private function capacity(int $productId): Builder
    {
        return DB::table('commerce_capacity')->where('product_id', $productId);
    }

    private function reservation(OrderItem $item): Builder
    {
        return DB::table('commerce_capacity_reservations')->where('order_item_id', $item->id);
    }
}
