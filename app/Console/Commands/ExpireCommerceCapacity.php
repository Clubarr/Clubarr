<?php

namespace App\Console\Commands;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Orders\OrderItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExpireCommerceCapacity extends Command
{
    protected $signature = 'clubarr:commerce-expire-capacity';

    protected $description = 'Release expired Commerce capacity reservations';

    public function handle(CapacityReservations $capacity): int
    {
        $ids = DB::table('commerce_capacity_reservations')->where('status', 'reserved')
            ->where('expires_at', '<=', now())->orderBy('expires_at')->orderBy('id')->limit(500)->pluck('order_item_id');
        foreach ($ids as $id) {
            $item = OrderItem::query()->findOrFail($id);
            $capacity->expire($item);
        }

        return self::SUCCESS;
    }
}
