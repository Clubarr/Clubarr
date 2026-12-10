<?php

namespace App\Commerce\Reports;

use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionCancelReasons;
use App\Commerce\Subscriptions\SubscriptionEvents;
use App\Commerce\Support\OutboxItem;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * F9-R (revision 4 UI §2.7): figures that need no payment ledger, per currency and never summed across
 * currencies. Gross = paid one-time orders (provider and manual separately) + verified paid subscription
 * periods (PERIOD_PAID). Refunds, disputes, fees and net come from the ledger (ChatGPT) and stay null here.
 */
final class CommerceReports
{
    private const PAID = ['paid', 'fulfilled', 'partially_fulfilled', 'refunded', 'partially_refunded', 'disputed', 'capacity_review'];

    /** @return array{from: string, to: string, currencies: array<string, array<string, mixed>>} */
    public function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        /** @var array<string, array<string, mixed>> $rows */
        $rows = [];

        foreach (Order::query()->whereIn('status', self::PAID)->whereBetween('paid_at', [$from, $to])->where('payment_source', '!=', 'none')
            ->get(['currency', 'total_minor', 'payment_source', 'snapshot']) as $o) {
            if (($o->snapshot['product']['kind'] ?? null) === 'subscription') {
                continue; // their money is counted per verified period
            }
            $r = $rows[$o->currency] ?? self::blank();
            $r[$o->payment_source === 'manual' ? 'manual_orders' : 'provider_orders'] += $o->total_minor;
            $r['gross'] += $o->total_minor;
            $r['payments']++;
            $rows[$o->currency] = $r;
        }

        foreach (OutboxItem::query()->where('kind', SubscriptionEvents::PERIOD_PAID)->whereBetween('created_at', [$from, $to])->get(['payload']) as $item) {
            $p = $item->payload;
            $currency = $p['currency'] ?? null;
            if (($p['trial'] ?? false) || (int) ($p['amount_minor'] ?? 0) < 1 || ! is_string($currency)) {
                continue;
            }
            $r = $rows[$currency] ?? self::blank();
            $r['subscription_periods'] += (int) $p['amount_minor'];
            $r['gross'] += (int) $p['amount_minor'];
            $r['payments']++;
            $rows[$currency] = $r;
        }

        $reasons = app(SubscriptionCancelReasons::class)->options();
        foreach (Subscription::query()->with('price:id,currency,amount_minor,interval,interval_count')->where('status', '!=', 'pending')->get() as $s) {
            $price = $s->price;
            if ($price === null) {
                continue;
            }
            $r = $rows[$price->currency] ?? self::blank();
            if (in_array($s->status, ['active', 'trialing', 'past_due'], true)) {
                $r['active_subscriptions']++;
                $months = ($price->interval === 'year' ? 12 : 1) * max(1, $price->interval_count);
                $r['mrr'] += $s->status === 'trialing' ? 0 : intdiv($price->amount_minor, $months);
            }
            if ($s->created_at !== null && $s->created_at->between($from, $to)) {
                $r['new_subscriptions']++;
            }
            if ($s->canceled_at !== null && $s->canceled_at->between($from, $to)) {
                $r['churned_subscriptions']++;
                $label = $s->cancel_reason === null ? __('No reason given') : ($reasons[$s->cancel_reason] ?? $s->cancel_reason);
                $r['churn_reasons'][$label] = ($r['churn_reasons'][$label] ?? 0) + 1;
            }
            $rows[$price->currency] = $r;
        }

        $promotions = DB::table('commerce_promotion_redemptions')->where('commerce_promotion_redemptions.status', 'redeemed')
            ->whereBetween('commerce_promotion_redemptions.updated_at', [$from, $to])
            ->join('commerce_promotions', 'commerce_promotions.id', '=', 'commerce_promotion_redemptions.promotion_id')
            ->join('commerce_orders', 'commerce_orders.id', '=', 'commerce_promotion_redemptions.order_id')
            ->groupBy('commerce_promotions.id', 'commerce_promotions.name', 'commerce_orders.currency')
            ->selectRaw('commerce_promotions.name as name, commerce_orders.currency as currency, count(*) as uses, sum(commerce_orders.discount_minor) as discount, sum(commerce_orders.total_minor) as revenue')
            ->get();
        foreach ($promotions as $p) {
            $currency = (string) $p->currency;
            $r = $rows[$currency] ?? self::blank();
            $r['promotions'][] = ['name' => (string) $p->name, 'uses' => (int) $p->uses, 'discount' => (int) $p->discount, 'revenue' => (int) $p->revenue];
            $rows[$currency] = $r;
        }

        ksort($rows);

        return ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'currencies' => $rows];
    }

    /** @return array<string, mixed> */
    private static function blank(): array
    {
        return ['provider_orders' => 0, 'manual_orders' => 0, 'subscription_periods' => 0, 'gross' => 0, 'payments' => 0,
            'refunds' => null, 'disputes' => null, 'fees' => null, 'net' => null, 'mrr' => 0, 'active_subscriptions' => 0,
            'new_subscriptions' => 0, 'churned_subscriptions' => 0, 'churn_reasons' => [], 'promotions' => []];
    }
}
