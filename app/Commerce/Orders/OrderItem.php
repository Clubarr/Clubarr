<?php

namespace App\Commerce\Orders;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use LogicException;

/**
 * A purchased item. The order snapshot preserves the product/price as sold.
 *
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property int $price_id
 * @property int $quantity
 * @property int $unit_minor
 * @property string $kind
 * @property ?string $recipient_email
 * @property ?int $recipient_user_id
 * @property string $fulfilment_status
 * @property ?string $fulfilment_error
 * @property int $attempts
 */
final class OrderItem extends Model
{
    protected $table = 'commerce_order_items';

    protected $guarded = ['id'];

    protected $hidden = ['recipient_email', 'recipient_user_id', 'fulfilment_error'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer', 'unit_minor' => 'integer', 'attempts' => 'integer',
            'recipient_email' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (self $item): void {
            if ($item->quantity < 1 || $item->unit_minor < 0 || ! in_array($item->kind, Product::KINDS, true)) {
                throw new InvalidArgumentException('Invalid order item.');
            }
        });
        self::updating(function (self $item): void {
            if (array_diff(array_keys($item->getDirty()), ['recipient_user_id', 'fulfilment_status', 'fulfilment_error', 'attempts', 'updated_at']) !== []) {
                throw new LogicException('Purchased items are immutable.');
            }
        });
        self::deleting(fn () => throw new LogicException('Purchased items cannot be deleted.'));
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Price, $this> */
    public function price(): BelongsTo
    {
        return $this->belongsTo(Price::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
