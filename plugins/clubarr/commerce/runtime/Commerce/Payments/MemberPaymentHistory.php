<?php

namespace App\Commerce\Payments;

use App\Commerce\Support\Money;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Recorded facts, not an assertion that the provider history is complete. */
final class MemberPaymentHistory
{
    /** @return array{complete: bool, limited: bool, payments: list<array<string, mixed>>, refunds: list<array<string, mixed>>} */
    public function forMember(User $member, ?int $limit = 100): array
    {
        $base = DB::table('commerce_payments as p')
            ->join('commerce_orders as o', 'o.id', '=', 'p.order_id')
            ->join('commerce_gateway_accounts as a', 'a.id', '=', 'p.gateway_account_id')
            ->where('o.user_id', $member->id)->whereColumn('o.gateway_account_id', 'p.gateway_account_id')
            ->where('o.payment_source', 'gateway')
            ->whereIn('p.status', ['succeeded', 'partially_refunded', 'refunded', 'disputed']);
        $confirmed = DB::table('commerce_refunds')->where('status', 'succeeded')
            ->whereNotNull('confirmed_at')->whereNotNull('provider_refund_ref')
            ->selectRaw('payment_id, currency, sum(amount_minor) as refunded_minor')->groupBy('payment_id', 'currency');
        $payments = (clone $base)->leftJoinSub($confirmed, 'r', function ($join): void {
            $join->on('r.payment_id', '=', 'p.id')->on('r.currency', '=', 'p.currency');
        })->orderByDesc('p.created_at')->orderByDesc('p.id');
        $refunds = (clone $base)->join('commerce_refunds as r', 'r.payment_id', '=', 'p.id')
            ->whereColumn('r.currency', 'p.currency')->where('r.status', 'succeeded')
            ->whereNotNull('r.confirmed_at')->whereNotNull('r.provider_refund_ref')
            ->orderByDesc('r.confirmed_at')->orderByDesc('r.id');
        if ($limit !== null) {
            $payments->limit($limit);
            $refunds->limit($limit);
        }

        return [
            'complete' => false,
            'limited' => $limit !== null,
            'payments' => $payments->get(['o.public_id as order', 'a.environment', 'a.gateway', 'p.status', 'p.currency', 'p.amount_minor',
                'p.created_at', 'p.period_start_epoch', 'p.period_end_epoch', 'r.refunded_minor'])
                ->map(fn ($p) => [
                    'order' => (string) $p->order, 'environment' => (string) $p->environment, 'gateway' => (string) $p->gateway,
                    'status' => (string) $p->status, 'currency' => (string) $p->currency,
                    'amount' => Money::of((int) $p->amount_minor, (string) $p->currency)->decimal(),
                    'refunded' => Money::of((int) ($p->refunded_minor ?? 0), (string) $p->currency)->decimal(),
                    'recordedAt' => Carbon::parse($p->created_at)->toIso8601String(),
                    'periodStart' => $p->period_start_epoch === null ? null : Carbon::createFromTimestampUTC((int) $p->period_start_epoch)->toIso8601String(),
                    'periodEnd' => $p->period_end_epoch === null ? null : Carbon::createFromTimestampUTC((int) $p->period_end_epoch)->toIso8601String(),
                ])->values()->all(),
            'refunds' => $refunds->get(['o.public_id as order', 'a.environment', 'a.gateway', 'r.amount_minor', 'r.currency', 'r.confirmed_at'])
                ->map(fn ($r) => [
                    'order' => (string) $r->order, 'environment' => (string) $r->environment, 'gateway' => (string) $r->gateway,
                    'currency' => (string) $r->currency, 'amount' => Money::of((int) $r->amount_minor, (string) $r->currency)->decimal(),
                    'confirmedAt' => Carbon::parse($r->confirmed_at)->toIso8601String(),
                ])->values()->all(),
        ];
    }
}
