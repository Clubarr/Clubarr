<?php

namespace App\Commerce\Gateways;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A currency a gateway account supports, with its minimum and payment types (C9, §4.15).
 *
 * @property int $gateway_account_id
 * @property string $currency
 * @property int $exponent
 * @property int $min_amount_minor
 * @property bool $one_time
 * @property bool $subscriptions
 * @property ?Carbon $verified_at
 * @property string $source
 */
final class GatewayCurrency extends Model
{
    protected $table = 'commerce_gateway_currencies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['exponent' => 'integer', 'min_amount_minor' => 'integer', 'one_time' => 'boolean', 'subscriptions' => 'boolean', 'verified_at' => 'datetime'];
    }
}
