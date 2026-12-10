<?php

namespace App\Commerce\Payments;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Read-only F9 ledger contract. Recorded FakeGateway sandbox facts only, never production revenue.
 * Capture dates are local observation dates; refund dates are local confirmation dates.
 * Pending refund counts reflect all unresolved reservations now, not only the requested interval.
 * Historical backfill, real provider coverage, disputes and fee evidence remain incomplete.
 */
final class PaymentLedgerTotals
{
    /** @return array{scope: string, complete: bool, currencies: array<string, array{captured: int, payments: int, refunds: int, pending_refunds: int, fees: null, disputes: null, net: null}>} */
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        if ($from->greaterThan($to)) {
            throw new InvalidArgumentException('Invalid ledger reporting interval.');
        }

        $rows = [];
        $payments = DB::table('commerce_payments as p')
            ->join('commerce_gateway_accounts as a', 'a.id', '=', 'p.gateway_account_id')
            ->where('a.gateway', 'fake')->where('a.environment', 'sandbox')
            ->whereIn('p.status', ['succeeded', 'partially_refunded', 'refunded', 'disputed'])
            ->whereBetween('p.created_at', [$from, $to])
            ->groupBy('p.currency')
            ->selectRaw('p.currency as currency, sum(p.amount_minor) as captured, count(*) as payments')->get();
        foreach ($payments as $payment) {
            $currency = (string) $payment->currency;
            $rows[$currency] = self::blank();
            $rows[$currency]['captured'] = (int) $payment->captured;
            $rows[$currency]['payments'] = (int) $payment->payments;
        }

        $refunds = DB::table('commerce_refunds as r')
            ->join('commerce_payments as p', 'p.id', '=', 'r.payment_id')
            ->join('commerce_gateway_accounts as a', 'a.id', '=', 'p.gateway_account_id')
            ->where('a.gateway', 'fake')->where('a.environment', 'sandbox')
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

        return ['scope' => 'fake_sandbox_recorded_only', 'complete' => false, 'currencies' => $rows];
    }

    /** @return array{captured: int, payments: int, refunds: int, pending_refunds: int, fees: null, disputes: null, net: null} */
    private static function blank(): array
    {
        return ['captured' => 0, 'payments' => 0, 'refunds' => 0, 'pending_refunds' => 0, 'fees' => null, 'disputes' => null, 'net' => null];
    }
}
