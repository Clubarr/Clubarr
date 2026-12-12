<?php

namespace App\Commerce\Promotions;

use App\Commerce\Orders\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One use of a promotion by one order (unique order_id). reserved at order creation, redeemed on the verified
 * payment, released when the order expires or fails. The snapshot never changes.
 *
 * @property int $id
 * @property int $promotion_id
 * @property int $code_id
 * @property ?int $user_id
 * @property int $order_id
 * @property array<string, mixed> $snapshot
 * @property string $status reserved|redeemed|released
 */
final class PromotionRedemption extends Model
{
    protected $table = 'commerce_promotion_redemptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
