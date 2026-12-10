<?php

namespace App\Commerce\Catalogue;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Something the shop sells (§4.1). Archived instead of deleted; the kind never changes.
 *
 * @property int $id
 * @property string $public_id
 * @property ?int $product_line_id
 * @property int $rank
 * @property string $kind
 * @property string $name
 * @property ?string $description
 * @property bool $active
 * @property string $visible
 * @property int $sort
 * @property ?int $invitation_template_id
 * @property ?int $credits
 * @property ?array<string, mixed> $eligibility
 * @property ?array<string, mixed> $refund_policy
 * @property ?Carbon $archived_at
 * @property ?string $image_key
 * @property ?string $category
 * @property bool $featured
 * @property ?int $created_by
 * @property ?int $updated_by
 */
final class Product extends Model
{
    use HasUlids;

    public const KINDS = ['access', 'subscription', 'credits', 'invitation', 'gift_invitation'];

    public const VISIBILITY = ['public', 'members', 'hidden'];

    protected $table = 'commerce_products';

    protected $guarded = ['id', 'public_id', 'kind'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'rank' => 'integer', 'sort' => 'integer', 'credits' => 'integer',
            'eligibility' => 'array', 'refund_policy' => 'array', 'archived_at' => 'datetime', 'featured' => 'boolean'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $product): void {
            if ($product->isDirty('kind')) {
                throw new LogicException('A product\'s kind never changes; create a new product.');
            }
        });
        self::deleting(fn () => throw new LogicException('Products are archived, never deleted.'));
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** One-time (no interval) or recurring prices. */
    public function recurring(): bool
    {
        return $this->kind === 'subscription';
    }

    /** @return HasMany<Price, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }

    /** @return BelongsTo<ProductLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(ProductLine::class, 'product_line_id');
    }
}
