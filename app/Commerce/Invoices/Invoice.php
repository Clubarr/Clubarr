<?php

namespace App\Commerce\Invoices;

use App\Commerce\Orders\Order;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * An issued document (revision 4 §4.9). Immutable: only legal_hold may change after issue; corrections go
 * through credit notes. Never deleted, and no anonymisation rewrites it (retention_until, C6).
 *
 * @property int $id
 * @property string $public_id
 * @property string $kind receipt
 * @property string $series
 * @property int $number
 * @property ?int $order_id
 * @property ?int $subscription_id
 * @property ?int $user_id
 * @property string $source_ref
 * @property int $seller_profile_id
 * @property array<string, ?string> $seller
 * @property array<string, mixed> $buyer_snapshot
 * @property list<array<string, mixed>> $lines_snapshot
 * @property string $currency
 * @property int $net_minor
 * @property ?int $tax_minor
 * @property int $gross_minor
 * @property string $tax_treatment
 * @property string $status
 * @property Carbon $issued_at
 * @property Carbon $retention_until
 * @property bool $legal_hold
 * @property-read string $display_number
 * @property-read ?Order $order
 */
final class Invoice extends Model
{
    use HasUlids;

    protected $table = 'commerce_invoices';

    protected $guarded = ['id', 'public_id'];

    protected $hidden = ['buyer_snapshot'];

    protected function casts(): array
    {
        return ['seller' => 'array', 'buyer_snapshot' => 'encrypted:array', 'lines_snapshot' => 'array', 'number' => 'integer', 'net_minor' => 'integer',
            'tax_minor' => 'integer', 'gross_minor' => 'integer', 'issued_at' => 'datetime', 'retention_until' => 'date', 'legal_hold' => 'boolean'];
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
        self::updating(function (self $invoice): void {
            if (array_diff(array_keys($invoice->getDirty()), ['legal_hold', 'updated_at']) !== []) {
                throw new LogicException('Issued documents are immutable; issue a credit note instead.');
            }
        });
        self::deleting(fn () => throw new LogicException('Issued documents are never deleted.'));
    }

    public function getDisplayNumberAttribute(): string
    {
        return $this->series.'-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
