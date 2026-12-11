<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Catalogue\Price;
use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\Data\SubscriptionPayment;
use App\Commerce\Gateways\Data\SubscriptionRequest;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\SubscriptionGateway;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\PaymentLedger;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The gateway side of subscriptions (F5, Claude): start a provider-managed subscription for an order, and
 * apply the provider's state from fresh fetches only. Every real transition bumps status_version and publishes
 * a versioned STATUS_CHANGED event; a verified paid period publishes PERIOD_PAID once. Grants, the active slot,
 * grace and recovery belong to the entitlement side (ChatGPT). No automatic charge retries, no proration.
 */
final class SubscriptionLifecycle
{
    public function __construct(private readonly GatewayRegistry $gateways, private readonly SubscriptionEvents $events) {}

    /** @return array{0: Subscription, 1: CheckoutStart} idempotent per order */
    public function start(Order $order, string $returnUrl, string $cancelUrl): array
    {
        $snapshot = $order->snapshot;
        if (($snapshot['product']['kind'] ?? null) !== 'subscription' || ($snapshot['price']['interval'] ?? null) === null) {
            throw new InvalidArgumentException('This order is not for a subscription.');
        }
        $account = $order->gatewayAccount;
        $gateway = $this->gateways->get($account->gateway);
        if (! $gateway instanceof SubscriptionGateway || ! $gateway->capabilities()->subscriptions) {
            throw new InvalidArgumentException('This gateway does not support subscriptions.');
        }
        $start = $gateway->createSubscription($account, new SubscriptionRequest(
            $order->public_id, Money::of((int) $order->total_minor, $order->currency), (string) $snapshot['price']['interval'], (int) ($snapshot['price']['interval_count'] ?? 1),
            (int) ($snapshot['price']['trial_days'] ?? 0), (string) ($snapshot['product']['name'] ?? 'Subscription'), $returnUrl, $cancelUrl, 'subscription:'.$order->public_id,
            Price::query()->where('public_id', $snapshot['price']['public_id'] ?? '')->value('id'),
        ));
        $subscription = DB::transaction(fn (): Subscription => Subscription::query()->lockForUpdate()->where('order_id', $order->id)->first()
            ?? Subscription::query()->create([
                'user_id' => $order->user_id, 'order_id' => $order->id, 'price_id' => Price::query()->where('public_id', $snapshot['price']['public_id'] ?? '')->value('id') ?? throw new InvalidArgumentException('The order\'s price no longer exists.'),
                'product_line_id' => $snapshot['product']['product_line_id'] ?? null, 'gateway_account_id' => $account->id,
                'provider_subscription_ref' => $start->providerRef, 'status' => 'pending',
            ]));

        return [$subscription, $start];
    }

    /** Applies the provider's current state (fresh fetch). */
    public function apply(Subscription $subscription): void
    {
        $subscription->refresh();
        $account = $subscription->gatewayAccount;
        $gateway = $this->gateways->get($account->gateway);
        if (! $gateway instanceof SubscriptionGateway || $subscription->provider_subscription_ref === null) {
            return;
        }
        $remote = $gateway->fetchSubscription($account, $subscription->provider_subscription_ref);
        $orderRef = $subscription->order()->value('public_id');
        if ($remote->orderReference !== $orderRef || $remote->environment !== $account->environment) {
            Audit::log('commerce.subscription.mismatch', $subscription, ['subscription' => $subscription->public_id, 'status' => $remote->status]);

            return;
        }

        DB::transaction(function () use ($subscription, $remote): void {
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            // A concurrent refresh may have committed while provider I/O was in flight.
            // Never assign a newer local version to an older observation.
            if ($locked->status_version !== $subscription->status_version
                || $locked->provider_subscription_ref !== $subscription->provider_subscription_ref
                || ($locked->current_period_end !== null && $remote->periodEnd !== null
                    && $remote->periodEnd->lessThan($locked->current_period_end))) {
                Audit::log('commerce.subscription.stale_observation', $locked, ['subscription' => $locked->public_id]);

                return;
            }
            $locked->fill([
                // Stripe: the Checkout session reference becomes the subscription reference once it exists.
                'provider_subscription_ref' => $remote->providerRef,
                'status' => $remote->status, 'cancel_at_period_end' => $remote->cancelAtPeriodEnd,
                'current_period_start' => $remote->periodStart, 'current_period_end' => $remote->periodEnd, 'trial_ends_at' => $remote->trialEnd,
                'canceled_at' => in_array($remote->status, ['canceled', 'expired'], true) ? ($locked->canceled_at ?? now()) : null,
            ]);
            if ($locked->isDirty(['status', 'cancel_at_period_end', 'current_period_end'])) {
                $locked->status_version++;
                $locked->save();
                $this->events->statusChanged($locked);
            } elseif ($locked->isDirty()) {
                $locked->save();
            }
            $payment = $remote->lastPayment;
            if ($payment !== null && $payment->paid) {
                $price = $this->paidPrice($locked, $payment);
                if ($price !== null) {
                    if ($locked->gatewayAccount->gateway === 'fake' && ! $payment->trial && $payment->amount->minor > 0) {
                        app(PaymentLedger::class)->recordPeriod($locked, $payment);
                    }
                    $published = $this->events->periodPaid($locked, $payment->reference, $payment->amount, $payment->periodStart, $payment->periodEnd, $payment->trial, $price);
                    if ($published && ! $payment->trial && $payment->amount->minor > 0) { // F9: one receipt per verified paid period
                        app(Outbox::class)->add(Invoices::PERIOD_KIND, Invoices::PERIOD_KIND.':'.$locked->public_id.':'.$payment->periodStart->getTimestamp(), [
                            'subscription' => $locked->id, 'payment_ref' => $payment->reference, 'amount_minor' => $payment->amount->minor, 'currency' => $payment->amount->currency,
                            'period_start' => $payment->periodStart->toIso8601String(), 'period_end' => $payment->periodEnd->toIso8601String(),
                        ]);
                    }
                } else {
                    Audit::log('commerce.subscription.payment_mismatch', $locked, ['subscription' => $locked->public_id, 'amount_minor' => $payment->amount->minor, 'currency' => $payment->amount->currency]);
                }
            }
        });
    }

    /**
     * The price a verified paid period was for, or null (fail-closed; F5-7 contract revision 2). Without a
     * change due: the current terms (the order total, or the last applied change's quote) in their currency,
     * at least that amount, as SettleCheckout. A trial counts only for a price with trial days, at zero,
     * inside the trial window. With a scheduled change due at this period: exactly the quote applies the
     * change; exactly the old terms keep the old price and fail the change for review; anything else is null.
     */
    private function paidPrice(Subscription $subscription, SubscriptionPayment $payment): ?Price
    {
        $current = Price::query()->find($subscription->price_id);
        if ($current === null || ! $payment->periodEnd->greaterThan($payment->periodStart)) {
            return null;
        }
        $order = $subscription->order()->firstOrFail(['id', 'currency', 'total_minor', 'snapshot']);
        if ($payment->trial) {
            $days = (int) ($order->snapshot['price']['trial_days'] ?? 0);

            return $payment->amount->currency === $order->currency && $days > 0 && $payment->amount->minor === 0
                && $payment->periodEnd->lessThanOrEqualTo($payment->periodStart->copy()->addDays($days)->addHour()) ? $current : null;
        }
        $applied = SubscriptionChange::query()->where('subscription_id', $subscription->id)->where('status', 'applied')->latest('id')->first();
        [$currency, $minimum] = $applied !== null ? [$applied->quote['currency'], $applied->quote['amount_minor']] : [$order->currency, (int) $order->total_minor];

        $change = SubscriptionChange::query()->where('subscription_id', $subscription->id)->where('status', 'scheduled')->lockForUpdate()->first();
        if ($change !== null && $change->effective_at !== null && $payment->periodStart->greaterThanOrEqualTo($change->effective_at->copy()->subHour())) {
            $quote = $change->quote;
            if ($payment->amount->currency === $quote['currency'] && $payment->amount->minor === $quote['amount_minor']) {
                $target = Price::query()->findOrFail($change->to_price_id);
                $change->forceFill(['status' => 'applied', 'active_slot' => null])->save();
                $subscription->forceFill(['price_id' => $target->id, 'scheduled_price_id' => null, 'scheduled_at' => null])->save();
                $this->events->changeApplied($subscription, $change, $payment->periodStart);

                return $target;
            }
            $old = $payment->amount->currency === $currency && $payment->amount->minor === $minimum;
            $change->forceFill(['status' => 'failed', 'active_slot' => null, 'failure_reason' => $old ? 'renewal_at_old_terms' : 'provider_terms_mismatch'])->save();
            $subscription->forceFill(['scheduled_price_id' => null, 'scheduled_at' => null])->save();
            PlanChangeReview::open($change, $subscription, (string) $change->failure_reason);

            return $old ? $current : null;
        }

        return $payment->amount->currency === $currency && $payment->amount->minor >= $minimum ? $current : null;
    }

    /** Asks the provider to cancel (at period end by default), then applies the confirmed state. */
    public function cancel(Subscription $subscription, bool $atPeriodEnd = true): void
    {
        $gateway = $this->gateways->get($subscription->gatewayAccount->gateway);
        if (! $gateway instanceof SubscriptionGateway || $subscription->provider_subscription_ref === null) {
            throw new InvalidArgumentException('This subscription cannot be canceled here.');
        }
        $gateway->cancelSubscription($subscription->gatewayAccount, $subscription->provider_subscription_ref, $atPeriodEnd);
        Audit::log('commerce.subscription.cancel_requested', $subscription, ['subscription' => $subscription->public_id, 'status' => $atPeriodEnd ? 'at_period_end' : 'now']);
        $this->apply($subscription->fresh());
    }
}
