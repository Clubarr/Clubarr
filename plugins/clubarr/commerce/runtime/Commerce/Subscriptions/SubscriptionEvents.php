<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Catalogue\Price;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * The contract between the gateway lifecycle (Claude) and the entitlement side (ChatGPT): durable, idempotent
 * outbox events. PERIOD_PAID is published only for a period whose payment was verified by a fresh provider
 * fetch, with the payment reference, amount, currency and period bounds; STATUS_CHANGED for normalised
 * status or cancel-at-period-end changes. Payloads hold references and amounts only.
 */
final class SubscriptionEvents
{
    public const PERIOD_PAID = 'commerce.subscription_period_paid';

    public const STATUS_CHANGED = 'commerce.subscription_status_changed';

    /** F5-7: informational; never grants anything (grants follow PERIOD_PAID.price). */
    public const CHANGE_SCHEDULED = 'commerce.subscription_change_scheduled';

    public const CHANGE_CANCELED = 'commerce.subscription_change_canceled';

    public const CHANGE_APPLIED = 'commerce.subscription_change_applied';

    public function __construct(private readonly Outbox $outbox) {}

    /**
     * Call inside the transaction that records the verified payment. $price is the price the verified payment
     * was for (F5-7 contract revision 2); a consumer that finds no price grants nothing. False when this
     * period was already published.
     */
    public function periodPaid(Subscription $subscription, string $paymentRef, Money $amount, CarbonInterface $start, CarbonInterface $end, bool $trial, Price $price): bool
    {
        $currency = $subscription->price()->value('currency');
        if ($paymentRef === '' || ! $end->greaterThan($start) || $amount->currency !== $currency || ($amount->minor === 0 && ! $trial)) {
            throw new InvalidArgumentException('A verified period needs a payment reference, an end after its start and the price currency.');
        }

        return $this->outbox->add(self::PERIOD_PAID, self::PERIOD_PAID.':'.$subscription->public_id.':'.$start->getTimestamp(), [
            'subscription' => $subscription->public_id, 'payment_ref' => $paymentRef, 'amount_minor' => $amount->minor, 'currency' => $amount->currency,
            'period_start' => $start->toIso8601String(), 'period_end' => $end->toIso8601String(), 'trial' => $trial, 'price' => $price->public_id,
        ]);
    }

    public function changeScheduled(Subscription $subscription, SubscriptionChange $change): bool
    {
        return $this->outbox->add(self::CHANGE_SCHEDULED, self::CHANGE_SCHEDULED.':'.$change->public_id, [
            'subscription' => $subscription->public_id, 'change' => $change->public_id,
            'from_price' => Price::query()->whereKey($change->from_price_id)->value('public_id'), 'to_price' => $change->quote['price'],
            'effective_at' => $change->effective_at?->toIso8601String(), 'quote' => $change->quote,
        ]);
    }

    public function changeCanceled(Subscription $subscription, SubscriptionChange $change): bool
    {
        return $this->outbox->add(self::CHANGE_CANCELED, self::CHANGE_CANCELED.':'.$change->public_id, ['subscription' => $subscription->public_id, 'change' => $change->public_id]);
    }

    public function changeApplied(Subscription $subscription, SubscriptionChange $change, CarbonInterface $periodStart): bool
    {
        return $this->outbox->add(self::CHANGE_APPLIED, self::CHANGE_APPLIED.':'.$change->public_id, [
            'subscription' => $subscription->public_id, 'change' => $change->public_id, 'price' => $change->quote['price'], 'period_start' => $periodStart->toIso8601String(),
        ]);
    }

    /**
     * Publishes the subscription's state at its current status_version. The caller increases status_version
     * in the same transaction as every real transition, so active → past_due → active publishes three events;
     * a retry of the same transition publishes nothing. Consumers apply events in version order and ignore
     * older ones. False when this version was already published.
     */
    public function statusChanged(Subscription $subscription): bool
    {
        return $this->outbox->add(self::STATUS_CHANGED, self::STATUS_CHANGED.':'.$subscription->public_id.':v'.$subscription->status_version, [
            'subscription' => $subscription->public_id, 'version' => $subscription->status_version, 'status' => $subscription->status,
            'cancel_at_period_end' => $subscription->cancel_at_period_end, 'current_period_end' => $subscription->current_period_end?->toIso8601String(),
        ]);
    }
}
