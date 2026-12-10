<?php

namespace App\Commerce\Orders;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Support\Money;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;

/**
 * Stored purchase facts. Payment and fulfilment transitions belong to their dedicated services.
 *
 * @property int $id
 * @property string $public_id
 * @property ?int $user_id
 * @property string $status
 * @property string $payment_source
 * @property array<string, mixed> $billing_snapshot
 * @property array<string, mixed> $tax_snapshot
 * @property array<string, mixed> $snapshot
 * @property string $currency
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property ?int $tax_minor
 * @property int $total_minor
 * @property ?int $gateway_account_id
 * @property ?string $checkout_ref
 * @property string $idempotency_key
 * @property ?Carbon $expires_at
 * @property ?Carbon $paid_at
 * @property ?Carbon $fulfilled_at
 * @property bool $legal_hold
 * @property-read ?User $buyer
 */
final class Order extends Model
{
    use HasUlids;

    public const SOURCES = ['gateway', 'manual', 'none'];

    public const OPEN_STATUSES = ['pending', 'requires_action', 'paid', 'partially_fulfilled', 'disputed', 'capacity_review'];

    protected $table = 'commerce_orders';

    protected $guarded = ['id', 'public_id'];

    protected $hidden = ['billing_snapshot', 'tax_snapshot', 'snapshot', 'checkout_ref', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'billing_snapshot' => 'encrypted:array', 'tax_snapshot' => 'array', 'snapshot' => 'array',
            'subtotal_minor' => 'integer', 'discount_minor' => 'integer', 'tax_minor' => 'integer', 'total_minor' => 'integer',
            'expires_at' => 'datetime', 'paid_at' => 'datetime', 'fulfilled_at' => 'datetime', 'legal_hold' => 'boolean',
        ];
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
        self::creating(function (self $order): void {
            if (! in_array($order->payment_source, self::SOURCES, true)) {
                throw new InvalidArgumentException('Invalid payment source.');
            }
            if (($order->payment_source === 'gateway') !== ($order->gateway_account_id !== null)) {
                throw new InvalidArgumentException('Gateway orders require a pinned account; other sources cannot have one.');
            }
            Money::of($order->subtotal_minor, $order->currency);
            Money::of($order->discount_minor, $order->currency);
            Money::of($order->total_minor, $order->currency);
            if ($order->tax_minor !== null) {
                Money::of($order->tax_minor, $order->currency);
            }
            if ($order->discount_minor > $order->subtotal_minor || ($order->payment_source === 'none') !== ($order->total_minor === 0)) {
                throw new InvalidArgumentException('Invalid order amounts or payment source.');
            }
        });
        self::updating(function (self $order): void {
            if (array_diff(array_keys($order->getDirty()), ['status', 'checkout_ref', 'expires_at', 'paid_at', 'fulfilled_at', 'legal_hold', 'updated_at']) !== []) {
                throw new LogicException('Order purchase facts are immutable.');
            }
        });
        self::deleting(fn () => throw new LogicException('Orders are retained for financial reconciliation.'));
    }

    public function totalMoney(): Money
    {
        return Money::of($this->total_minor, $this->currency);
    }

    /** @return HasMany<Invoice, $this> F9 issued documents */
    public function documents(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<GatewayAccount, $this> */
    public function gatewayAccount(): BelongsTo
    {
        return $this->belongsTo(GatewayAccount::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
