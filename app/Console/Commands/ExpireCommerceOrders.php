<?php

namespace App\Console\Commands;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\Promotions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Closes gateway checkouts past their deadline. Each order is settled from a fresh fetch first, so a late payment is never lost. */
final class ExpireCommerceOrders extends Command
{
    protected $signature = 'clubarr:commerce-expire-orders';

    protected $description = 'Expire abandoned Commerce checkouts and release their capacity';

    public function handle(SettleCheckout $settle, CapacityReservations $capacity): int
    {
        Order::query()->whereIn('status', ['pending', 'requires_action'])->where('expires_at', '<=', now())->orderBy('id')->limit(200)->get()
            ->each(function (Order $order) use ($settle, $capacity): void {
                try {
                    if ($order->checkout_ref !== null && $settle->settle($order, forExpiry: true) !== $order->status) {
                        return;
                    }
                } catch (Throwable $e) {
                    report($e);

                    return; // provider unreachable: try again next run rather than expire a possibly paid order
                }
                DB::transaction(function () use ($order, $capacity): void {
                    if (Order::query()->whereKey($order->id)->whereIn('status', ['pending', 'requires_action'])->update(['status' => 'expired', 'updated_at' => now()]) === 1) {
                        $order->items->each(fn ($item) => $capacity->release($item));
                        app(Promotions::class)->release($order);
                    }
                });
            });

        return self::SUCCESS;
    }
}
