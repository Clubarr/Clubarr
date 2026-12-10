<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Catalogue\Price;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A provider-managed subscription, normalised (revision 4 §5.2). The gateway lifecycle writes it from fresh
 * provider fetches; the provider's "active" alone never grants access (grants come from verified periods,
 * SubscriptionEvents::PERIOD_PAID). The active slot is claimed and released by the entitlement side.
 *
 * @property int $id
 * @property string $public_id
 * @property ?int $user_id null once the member's account was deleted (history is kept, R8)
 * @property int $order_id
 * @property int $price_id
 * @property ?int $product_line_id
 * @property int $gateway_account_id
 * @property ?string $provider_subscription_ref
 * @property string $status pending|active|trialing|past_due|suspended|canceled|expired
 * @property ?int $active_slot
 * @property ?Carbon $current_period_start
 * @property ?Carbon $current_period_end
 * @property bool $cancel_at_period_end
 * @property int $status_version increases with every status transition (event ordering and dedupe)
 * @property ?Carbon $trial_ends_at
 * @property ?int $scheduled_price_id
 * @property ?Carbon $scheduled_at
 * @property ?int $last_payment_id
 * @property ?Carbon $canceled_at
 * @property ?string $cancel_reason R11 key from SubscriptionCancelReasons
 * @property ?string $cancel_comment R11 free text (encrypted)
 */
final class Subscription extends Model
{
    use HasUlids;

    public const STATUSES = ['pending', 'active', 'trialing', 'past_due', 'suspended', 'canceled', 'expired'];

    protected $table = 'commerce_subscriptions';

    protected $guarded = ['id', 'public_id'];

    /** Same defaults as the table, so a new model is complete before it is reloaded. */
    protected $attributes = ['status' => 'pending', 'cancel_at_period_end' => false, 'status_version' => 0];

    protected function casts(): array
    {
        return ['active_slot' => 'integer', 'cancel_at_period_end' => 'boolean', 'status_version' => 'integer', 'current_period_start' => 'datetime', 'current_period_end' => 'datetime',
            'trial_ends_at' => 'datetime', 'scheduled_at' => 'datetime', 'canceled_at' => 'datetime', 'cancel_comment' => 'encrypted'];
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
        self::saving(function (self $subscription): void {
            if (! in_array($subscription->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Unknown subscription status: {$subscription->status}");
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Price, $this> */
    public function price(): BelongsTo
    {
        return $this->belongsTo(Price::class);
    }

    /** @return BelongsTo<GatewayAccount, $this> */
    public function gatewayAccount(): BelongsTo
    {
        return $this->belongsTo(GatewayAccount::class);
    }
}
