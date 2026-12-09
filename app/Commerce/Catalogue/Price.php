<?php

namespace App\Commerce\Catalogue;

use App\Commerce\Support\Money;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A price (§4.1). Immutable: only `active` may change; a new amount or term is a new price.
 * Orders store `snapshot()` so later catalogue changes never alter what was bought.
 *
 * @property int $id
 * @property string $public_id
 * @property int $product_id
 * @property string $currency
 * @property int $amount_minor
 * @property string $tax_mode
 * @property ?string $interval
 * @property int $interval_count
 * @property int $trial_days
 * @property ?int $access_days
 * @property bool $active
 * @property ?int $created_by
 * @property-read Product $product
 */
final class Price extends Model
{
    use HasUlids;

    public const TAX_MODES = ['inclusive', 'exclusive', 'none'];

    public const INTERVALS = ['day', 'week', 'month', 'year'];

    protected $table = 'commerce_prices';

    protected $guarded = ['id', 'public_id'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'interval_count' => 'integer', 'trial_days' => 'integer', 'access_days' => 'integer', 'active' => 'boolean'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $price): void {
            if (array_diff(array_keys($price->getDirty()), ['active', 'updated_at']) !== []) {
                throw new LogicException('Prices are immutable; create a new price instead.');
            }
        });
        self::deleting(fn () => throw new LogicException('Prices are never deleted; deactivate them.'));
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function money(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    /**
     * What an order keeps of the catalogue at purchase (the F1c order snapshot uses this verbatim).
     *
     * @return array{product: array<string, mixed>, price: array<string, mixed>}
     */
    public function snapshot(): array
    {
        $product = $this->product;

        return [
            'product' => ['public_id' => $product->public_id, 'kind' => $product->kind, 'name' => $product->name, 'product_line_id' => $product->product_line_id,
                'rank' => $product->rank, 'credits' => $product->credits, 'invitation_template_id' => $product->invitation_template_id],
            'price' => ['public_id' => $this->public_id, 'amount_minor' => $this->amount_minor, 'currency' => $this->currency, 'tax_mode' => $this->tax_mode,
                'interval' => $this->interval, 'interval_count' => $this->interval_count, 'trial_days' => $this->trial_days, 'access_days' => $this->access_days],
        ];
    }
}
