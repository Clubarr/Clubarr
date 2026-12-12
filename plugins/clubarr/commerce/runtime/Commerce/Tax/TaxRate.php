<?php

namespace App\Commerce\Tax;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * An explicitly configured flat rate for exclusive prices (R3).
 * Valid from active_from, up to but not including active_to.
 *
 * @property int $id
 * @property string $country
 * @property int $rate_bp
 * @property string $label
 * @property Carbon $active_from
 * @property ?Carbon $active_to
 * @property ?int $created_by
 * @property ?int $updated_by
 */
final class TaxRate extends Model
{
    protected $table = 'commerce_tax_rates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_bp' => 'integer', 'active_from' => 'date:Y-m-d', 'active_to' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        self::saving(function (self $rate): void {
            $rate->country = TaxRates::country($rate->country);
            if ($rate->rate_bp < 0 || $rate->rate_bp > 2_147_483_647) {
                throw new InvalidArgumentException('Tax rate is outside the supported range.');
            }
            if ($rate->active_to !== null && $rate->active_to->lte($rate->active_from)) {
                throw new InvalidArgumentException('Tax rate end date must follow its start date.');
            }
        });
    }
}
