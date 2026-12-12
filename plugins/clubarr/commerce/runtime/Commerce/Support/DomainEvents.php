<?php

namespace App\Commerce\Support;

use App\Services\Audit;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Commerce domain events (§6.3): written once per state transition, inside its transaction, to the
 * audit log. Payloads are minimised to references, amounts and status; anything else is dropped.
 */
final class DomainEvents
{
    public const EVENTS = [
        'commerce.order_paid', 'commerce.zero_total_fulfilled', 'commerce.order_failed', 'commerce.fulfilled', 'commerce.fulfilment_failed',
        'commerce.subscription_started', 'commerce.subscription_renewed', 'commerce.subscription_payment_failed', 'commerce.subscription_canceled',
        'commerce.access_expired', 'commerce.credits_purchased', 'commerce.credits_consumed', 'commerce.invitation_purchased',
        'commerce.invitation_redeemed', 'commerce.refunded', 'commerce.dispute_opened', 'commerce.dispute_closed',
    ];

    private const PAYLOAD_KEYS = ['order', 'order_item', 'product', 'price', 'subscription', 'payment', 'refund', 'dispute', 'amount_minor', 'currency', 'status', 'quantity'];

    /** @param  array<string, mixed>  $payload */
    public function record(string $event, ?Model $subject, array $payload): void
    {
        if (! in_array($event, self::EVENTS, true)) {
            throw new InvalidArgumentException("Unknown commerce event: {$event}");
        }
        Audit::log($event, $subject, array_intersect_key($payload, array_flip(self::PAYLOAD_KEYS)));
    }
}
