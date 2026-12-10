<?php

namespace App\Commerce\Catalogue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A tier family (R1): a member has at most one active plan per line; products carry a rank in it.
 *
 * @property int $id
 * @property string $name
 * @property int $sort
 * @property string $change_policy
 * @property ?Carbon $archived_at
 * @property ?int $renewal_reminder_days R5: null = default (7 for yearly plans, off otherwise), 0 = off
 */
final class ProductLine extends Model
{
    protected $table = 'commerce_product_lines';

    protected $fillable = ['name', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'archived_at' => 'datetime', 'renewal_reminder_days' => 'integer'];
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new LogicException('Product lines are archived, never deleted.'));
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'product_line_id');
    }
}
