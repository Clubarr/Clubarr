<?php

namespace App\Commerce\Reconciliation;

use App\Commerce\Orders\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reconciliation finding. Review status "open" puts it in the review queue; "none" is a plain record.
 *
 * @property int $id
 * @property int $run_id
 * @property ?int $order_id
 * @property string $provider_ref
 * @property string $kind pending_check|payment_check|subscription_check
 * @property string $finding matched|mismatch|missing_local|unmatched_external
 * @property ?array<string, mixed> $details
 * @property string $review_status none|open|resolved|ignored
 * @property ?int $resolved_by
 * @property ?string $resolution_note
 * @property ?Carbon $resolved_at
 * @property-read ?Order $order
 */
final class ReconciliationItem extends Model
{
    protected $table = 'commerce_reconciliation_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
