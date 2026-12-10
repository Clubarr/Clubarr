<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Catalogue\Price;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A plan change at renewal (F5-7, contract revision 2). requested: local only; scheduled: the provider
 * confirmed; applied: a verified paid period at the quoted terms; canceled; failed. active_slot = 1 while
 * requested or scheduled, so a subscription has at most one open change. The quote never changes.
 *
 * @property int $id
 * @property string $public_id
 * @property int $subscription_id
 * @property int $from_price_id
 * @property int $to_price_id
 * @property string $status
 * @property ?int $active_slot
 * @property ?Carbon $effective_at
 * @property ?int $requested_by
 * @property array{price: string, currency: string, amount_minor: int, subtotal_minor: int, tax_minor: ?int, interval: string, interval_count: int, tax_snapshot: array<string, mixed>, country: string, quoted_for: string} $quote
 * @property ?string $idempotency_key
 * @property ?string $provider_change_ref
 * @property ?string $failure_reason
 */
final class SubscriptionChange extends Model
{
    use HasUlids;

    public const STATUSES = ['requested', 'scheduled', 'applied', 'canceled', 'failed'];

    protected $table = 'commerce_subscription_changes';

    protected $guarded = ['id', 'public_id'];

    protected function casts(): array
    {
        return ['quote' => 'array', 'effective_at' => 'datetime', 'active_slot' => 'integer'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected static function booted(): void
    {
        self::saving(function (self $change): void {
            if (! in_array($change->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Unknown change status: {$change->status}");
            }
            if ($change->exists && $change->isDirty('quote')) {
                throw new InvalidArgumentException('A change quote is immutable.');
            }
        });
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<Price, $this> */
    public function toPrice(): BelongsTo
    {
        return $this->belongsTo(Price::class, 'to_price_id');
    }
}
