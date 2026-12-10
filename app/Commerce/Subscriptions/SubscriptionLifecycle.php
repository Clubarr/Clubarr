<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Catalogue\Price;
use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\Data\SubscriptionPayment;
use App\Commerce\Gateways\Data\SubscriptionRequest;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\SubscriptionGateway;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Money;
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
                if ($this->verifiedPeriod($locked, $payment)) {
                    $this->events->periodPaid($locked, $payment->reference, $payment->amount, $payment->periodStart, $payment->periodEnd, $payment->trial);
                } else {
                    Audit::log('commerce.subscription.payment_mismatch', $locked, ['subscription' => $locked->public_id, 'amount_minor' => $payment->amount->minor, 'currency' => $payment->amount->currency]);
                }
            }
        });
    }

    /**
     * Same rule as SettleCheckout: the provider must have charged at least what Clubarr asked for (the order
     * total, in its currency). A trial counts only for a price with trial days, at zero, inside the trial window.
     */
    private function verifiedPeriod(Subscription $subscription, SubscriptionPayment $payment): bool
    {
        $order = $subscription->order()->firstOrFail(['id', 'currency', 'total_minor', 'snapshot']);
        if ($payment->amount->currency !== $order->currency || ! $payment->periodEnd->greaterThan($payment->periodStart)) {
            return false;
        }
        if ($payment->trial) {
            $days = (int) ($order->snapshot['price']['trial_days'] ?? 0);

            return $days > 0 && $payment->amount->minor === 0 && $payment->periodEnd->lessThanOrEqualTo($payment->periodStart->copy()->addDays($days)->addHour());
        }

        return $payment->amount->minor >= (int) $order->total_minor;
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
