<?php

namespace App\Commerce\Promotions;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A promotion campaign (revision 4 §4.6). Percent (1–100) or a fixed amount in one currency. redeemed_count
 * covers reserved and redeemed uses and only changes through Promotions (atomic conditional updates).
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $kind percent|fixed
 * @property int $value
 * @property ?string $currency
 * @property ?list<int> $applies_to
 * @property string $audience all|new_customers
 * @property bool $first_period_only
 * @property ?Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property ?int $max_redemptions
 * @property int $redeemed_count
 * @property ?int $per_customer_limit
 * @property bool $active
 */
final class Promotion extends Model
{
    use HasUlids;

    public const KINDS = ['percent', 'fixed'];

    public const AUDIENCES = ['all', 'new_customers'];

    protected $table = 'commerce_promotions';

    protected $guarded = ['id', 'public_id', 'redeemed_count'];

    protected $attributes = ['redeemed_count' => 0, 'audience' => 'all', 'first_period_only' => false, 'active' => true];

    protected function casts(): array
    {
        return ['value' => 'integer', 'applies_to' => 'array', 'first_period_only' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'max_redemptions' => 'integer', 'redeemed_count' => 'integer', 'per_customer_limit' => 'integer', 'active' => 'boolean'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function booted(): void
    {
        self::saving(function (self $p): void {
            $valid = in_array($p->kind, self::KINDS, true) && in_array($p->audience, self::AUDIENCES, true) && $p->value > 0
                && ($p->kind === 'percent' ? $p->value <= 100 && $p->currency === null : preg_match('/^[A-Z]{3}$/', (string) $p->currency) === 1)
                && ($p->starts_at === null || $p->ends_at === null || $p->ends_at->greaterThan($p->starts_at));
            if (! $valid) {
                throw new InvalidArgumentException('Invalid promotion.');
            }
        });
    }

    /** @return HasMany<PromotionCode, $this> */
    public function codes(): HasMany
    {
        return $this->hasMany(PromotionCode::class);
    }

    /** @return HasMany<PromotionRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PromotionRedemption::class);
    }
}
