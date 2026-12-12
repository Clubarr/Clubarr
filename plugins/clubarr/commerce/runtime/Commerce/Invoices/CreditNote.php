<?php

namespace App\Commerce\Invoices;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A credit note against an issued receipt (revision 4 §4.9). Immutable like the receipt: only legal_hold may
 * change; never deleted.
 *
 * @property int $id
 * @property string $public_id
 * @property string $series
 * @property int $number
 * @property int $invoice_id
 * @property ?int $user_id
 * @property string $refund_ref
 * @property string $reason
 * @property array<string, ?string> $seller
 * @property array<string, mixed> $buyer_snapshot
 * @property string $currency
 * @property int $net_minor
 * @property ?int $tax_minor
 * @property int $gross_minor
 * @property Carbon $issued_at
 * @property Carbon $retention_until
 * @property bool $legal_hold
 * @property-read string $display_number
 * @property-read Invoice $invoice
 */
final class CreditNote extends Model
{
    use HasUlids;

    protected $table = 'commerce_credit_notes';

    protected $guarded = ['id', 'public_id'];

    protected $hidden = ['buyer_snapshot'];

    protected function casts(): array
    {
        return ['seller' => 'array', 'buyer_snapshot' => 'encrypted:array', 'number' => 'integer', 'net_minor' => 'integer', 'tax_minor' => 'integer',
            'gross_minor' => 'integer', 'issued_at' => 'datetime', 'retention_until' => 'date', 'legal_hold' => 'boolean'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $note): void {
            if (array_diff(array_keys($note->getDirty()), ['legal_hold', 'updated_at']) !== []) {
                throw new LogicException('Issued credit notes are immutable.');
            }
        });
        self::deleting(fn () => throw new LogicException('Issued credit notes are never deleted.'));
    }

    public function getDisplayNumberAttribute(): string
    {
        return $this->series.'-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
