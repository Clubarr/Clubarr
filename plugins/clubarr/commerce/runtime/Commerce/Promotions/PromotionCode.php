<?php

namespace App\Commerce\Promotions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $promotion_id
 * @property string $code upper-case, so lookups are case-insensitive
 * @property bool $active
 */
final class PromotionCode extends Model
{
    protected $table = 'commerce_promotion_codes';

    protected $guarded = ['id'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public static function normalise(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    protected static function booted(): void
    {
        self::saving(function (self $code): void {
            $code->code = self::normalise($code->code);
            if (preg_match('/^[A-Z0-9_-]{3,40}$/', $code->code) !== 1) {
                throw new InvalidArgumentException('A code has 3–40 letters, digits, - or _.');
            }
        });
    }

    /** @return BelongsTo<Promotion, $this> */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }
}
