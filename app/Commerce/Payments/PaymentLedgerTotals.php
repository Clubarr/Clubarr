<?php

namespace App\Commerce\Payments;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Read-only F9 ledger contract. Recorded verified sandbox facts only, never production revenue.
 * Capture dates are local observation dates; refund dates are local confirmation dates.
 * Pending refund counts reflect all unresolved reservations now, not only the requested interval.
 * Historical backfill, real provider coverage, disputes and fee evidence remain incomplete.
 */
final class PaymentLedgerTotals
{
    /** @return array{scope: string, complete: bool, currencies: array<string, array{captured: int, payments: int, refunds: int, pending_refunds: int, fees: ?int, disputes: null, net: null}>, gateways: array<string, array<string, array{captured: int, payments: int, fees: ?int}>>} */
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        if ($from->greaterThan($to)) {
            throw new InvalidArgumentException('Invalid ledger reporting interval.');
        }

        $rows = [];
        $captureQuery = DB::table('commerce_payments as p')
            ->join('commerce_gateway_accounts as a', 'a.id', '=', 'p.gateway_account_id')
            ->join('commerce_orders as o', 'o.id', '=', 'p.order_id')
            ->whereColumn('o.gateway_account_id', 'p.gateway_account_id')->where('o.payment_source', 'gateway')
            ->whereIn('a.gateway', ['fake', 'stripe', 'paypal'])->where('a.environment', 'sandbox')
            ->whereIn('p.status', ['succeeded', 'partially_refunded', 'refunded', 'disputed'])
            ->whereBetween('p.created_at', [$from, $to]);
        $payments = (clone $captureQuery)->groupBy('p.currency')
            ->selectRaw('p.currency as currency, sum(p.amount_minor) as captured, count(*) as payments, count(p.fee_minor) as fee_count, sum(p.fee_minor) as fee_total')->get();
        foreach ($payments as $payment) {
            $currency = (string) $payment->currency;
            $rows[$currency] = self::blank();
            $rows[$currency]['captured'] = (int) $payment->captured;
            $rows[$currency]['payments'] = (int) $payment->payments;
            $rows[$currency]['fees'] = (int) $payment->fee_count === (int) $payment->payments ? (int) $payment->fee_total : null;
        }

        $gateways = [];
        foreach ((clone $captureQuery)->groupBy('p.currency', 'a.gateway')->orderBy('p.currency')->orderBy('a.gateway')
            ->selectRaw('p.currency as currency, a.gateway as gateway, sum(p.amount_minor) as captured, count(*) as payments, count(p.fee_minor) as fee_count, sum(p.fee_minor) as fee_total')->get() as $payment) {
            $gateways[(string) $payment->currency][(string) $payment->gateway] = [
                'captured' => (int) $payment->captured, 'payments' => (int) $payment->payments,
                'fees' => (int) $payment->fee_count === (int) $payment->payments ? (int) $payment->fee_total : null,
            ];
        }

        $refunds = DB::table('commerce_refunds as r')
            ->join('commerce_payments as p', 'p.id', '=', 'r.payment_id')
            ->join('commerce_gateway_accounts as a', 'a.id', '=', 'p.gateway_account_id')
            ->join('commerce_orders as o', 'o.id', '=', 'p.order_id')
            ->whereColumn('o.gateway_account_id', 'p.gateway_account_id')->where('o.payment_source', 'gateway')
            ->whereIn('a.gateway', ['fake', 'stripe', 'paypal'])->where('a.environment', 'sandbox')
            ->whereColumn('r.currency', 'p.currency');
        foreach ((clone $refunds)->where('r.status', 'succeeded')->whereNotNull('r.provider_refund_ref')
            ->whereBetween('r.confirmed_at', [$from, $to])->groupBy('r.currency')
            ->selectRaw('r.currency as currency, sum(r.amount_minor) as refunds')->get() as $refund) {
            $currency = (string) $refund->currency;
            $rows[$currency] ??= self::blank();
            $rows[$currency]['refunds'] = (int) $refund->refunds;
        }
        foreach ((clone $refunds)->where('r.status', 'pending')->groupBy('r.currency')
            ->selectRaw('r.currency as currency, count(*) as pending_refunds')->get() as $refund) {
            $currency = (string) $refund->currency;
            $rows[$currency] ??= self::blank();
            $rows[$currency]['pending_refunds'] = (int) $refund->pending_refunds;
        }

        ksort($rows);

        return ['scope' => 'recorded_sandbox_captures', 'complete' => false, 'currencies' => $rows, 'gateways' => $gateways];
    }

    /** @return array{captured: int, payments: int, refunds: int, pending_refunds: int, fees: ?int, disputes: null, net: null} */
    private static function blank(): array
    {
        return ['captured' => 0, 'payments' => 0, 'refunds' => 0, 'pending_refunds' => 0, 'fees' => null, 'disputes' => null, 'net' => null];
    }
}
