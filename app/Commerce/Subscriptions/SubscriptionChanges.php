<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Catalogue\Price;
use App\Commerce\Gateways\Data\PlanChangeRequest;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\PlanChangeGateway;
use App\Commerce\Support\Money;
use App\Commerce\Support\OutboxItem;
use App\Commerce\Tax\PriceQuote;
use App\Commerce\Tax\TaxRates;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * F5-7 plan changes at renewal (contract revision 2, Clubarr-dev #27). The change and its immutable quote are
 * reserved locally first, the provider is called outside any database lock, and only the provider's
 * confirmation makes it "scheduled". An error leaves it "requested" for review; a second schedule is never
 * created. Nothing here grants access: grants follow PERIOD_PAID.price from a verified renewal.
 */
final class SubscriptionChanges
{
    public function __construct(private readonly GatewayRegistry $gateways, private readonly SubscriptionEvents $events, private readonly TaxRates $taxRates) {}

    public static function enabled(): bool
    {
        return (bool) config('clubarr.commerce_plan_changes');
    }

    public function request(Subscription $subscription, Price $target, ?User $by): SubscriptionChange
    {
        $gateway = $this->gateway($subscription);
        $change = DB::transaction(function () use ($subscription, $target, $by): SubscriptionChange {
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $to = Price::query()->with('product')->lockForUpdate()->findOrFail($target->id);
            $from = Price::query()->with('product')->findOrFail($locked->price_id);
            $this->assertAllowed($locked, $from, $to);
            $country = (string) ($locked->order->billing_snapshot['country'] ?? '');
            $effective = $locked->current_period_end;
            $quote = PriceQuote::calculate($to, 1, Money::of(0, $to->currency), $country, $effective->toDateString(), $this->taxRates);

            return SubscriptionChange::query()->create([
                'subscription_id' => $locked->id, 'from_price_id' => $from->id, 'to_price_id' => $to->id, 'mode' => 'at_renewal', 'status' => 'requested',
                'active_slot' => 1, 'effective_at' => $effective, 'requested_by' => $by?->id,
                'idempotency_key' => hash('sha256', 'plan-change:'.$locked->public_id.':'.$to->public_id.':'.Str::ulid()),
                'quote' => [
                    'price' => $to->public_id, 'currency' => $quote->total->currency, 'amount_minor' => $quote->total->minor, 'subtotal_minor' => $quote->subtotal->minor,
                    'tax_minor' => $quote->tax?->minor, 'interval' => (string) $to->interval, 'interval_count' => $to->interval_count,
                    'tax_snapshot' => $quote->taxSnapshot, 'country' => $country, 'quoted_for' => $effective->toIso8601String(),
                ],
            ]);
        });

        try {
            $ref = $gateway->scheduleChange($subscription->gatewayAccount, (string) $subscription->provider_subscription_ref, new PlanChangeRequest(
                Money::of($change->quote['amount_minor'], $change->quote['currency']), $change->quote['interval'], $change->quote['interval_count'],
                (string) ($target->product->name ?? 'Subscription'), $change->effective_at ?? now(), (string) $change->idempotency_key,
            ));
        } catch (Throwable $e) {
            report($e);
            PlanChangeReview::open($change, $subscription, 'provider_error');

            throw new RuntimeException('The payment provider did not confirm the plan change.', 0, $e);
        }

        return DB::transaction(function () use ($change, $ref, $by): SubscriptionChange {
            $locked = SubscriptionChange::query()->lockForUpdate()->findOrFail($change->id);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($locked->subscription_id);
            if ($locked->status === 'requested') {
                $locked->forceFill(['status' => 'scheduled', 'provider_change_ref' => $ref])->save();
                $subscription->forceFill(['scheduled_price_id' => $locked->to_price_id, 'scheduled_at' => $locked->effective_at])->save();
                $this->events->changeScheduled($subscription, $locked);
                Audit::log('commerce.subscription.change_scheduled', $subscription, ['subscription' => $subscription->public_id, 'change' => $locked->public_id], $by?->id);
            }

            return $locked;
        });
    }

    /** Cancels a scheduled change once the provider confirmed it; the old plan simply continues. */
    public function cancel(SubscriptionChange $change, ?User $by): void
    {
        $subscription = $change->subscription;
        if ($change->status !== 'scheduled' || $change->provider_change_ref === null) {
            throw new InvalidArgumentException('Only a scheduled change can be cancelled.');
        }
        try {
            $this->gateway($subscription)->cancelChange($subscription->gatewayAccount, (string) $subscription->provider_subscription_ref, $change->provider_change_ref);
        } catch (Throwable $e) {
            report($e);
            PlanChangeReview::open($change, $subscription, 'uncertain');

            throw new RuntimeException('The payment provider did not confirm the cancellation of the plan change.', 0, $e);
        }
        DB::transaction(function () use ($change, $by): void {
            $locked = SubscriptionChange::query()->lockForUpdate()->findOrFail($change->id);
            $sub = Subscription::query()->lockForUpdate()->findOrFail($locked->subscription_id);
            if ($locked->status !== 'scheduled') {
                return;
            }
            $locked->forceFill(['status' => 'canceled', 'active_slot' => null])->save();
            $sub->forceFill(['scheduled_price_id' => null, 'scheduled_at' => null])->save();
            $this->events->changeCanceled($sub, $locked);
            Audit::log('commerce.subscription.change_canceled', $sub, ['subscription' => $sub->public_id, 'change' => $locked->public_id], $by?->id);
        });
    }

    private function gateway(Subscription $subscription): PlanChangeGateway
    {
        if (! self::enabled()) {
            throw new InvalidArgumentException('Plan changes are not available yet.');
        }
        $gateway = $this->gateways->get($subscription->gatewayAccount->gateway);
        if (! $gateway instanceof PlanChangeGateway || $subscription->provider_subscription_ref === null) {
            throw new InvalidArgumentException('This payment provider does not support plan changes yet.');
        }

        return $gateway;
    }

    /** Q4 and the capacity rule; all checked under the subscription lock, before any provider call. */
    private function assertAllowed(Subscription $sub, Price $from, Price $to): void
    {
        $line = $sub->product_line_id;
        $refuse = match (true) {
            ! in_array($sub->status, ['active', 'trialing'], true), $sub->cancel_at_period_end,
            $sub->current_period_end === null || $sub->current_period_end->isPast() => 'This plan cannot be changed now.',
            ! OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->where('key', 'like', SubscriptionEvents::PERIOD_PAID.':'.$sub->public_id.':%')->exists() => 'The current plan has no verified payment yet.',
            $line === null || $to->product->product_line_id !== $line => 'A plan can only change within its product line.',
            $to->id === $from->id || ! $to->active || ! $to->product->active || $to->product->archived_at !== null
                || $to->product->kind !== 'subscription' || $to->interval === null => 'That plan is not available.',
            $to->currency !== $from->currency => 'A plan change keeps the currency.',
            SubscriptionChange::query()->where('subscription_id', $sub->id)->where('active_slot', 1)->exists() => 'A plan change is already pending.',
            // Until ChatGPT's write-side capacity contract exists, limited products are refused before the provider is asked.
            DB::table('commerce_capacity')->where('product_id', $to->product_id)->exists() => 'That plan has limited places and cannot be switched to yet.',
            default => null,
        };
        if ($refuse !== null) {
            throw new InvalidArgumentException($refuse);
        }
    }
}
