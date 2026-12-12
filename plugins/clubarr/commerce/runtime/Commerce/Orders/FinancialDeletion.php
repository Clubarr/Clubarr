<?php

namespace App\Commerce\Orders;

use App\Commerce\Subscriptions\DeletionCancellations;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Sandbox operational-record privacy guard. Issued documents and provider cancellation are later phases. */
final class FinancialDeletion
{
    /** Terminal states whose sandbox operational snapshots may be anonymized. */
    private const TERMINAL = ['expired', 'failed', 'fulfilled', 'fulfilled_without_payment', 'refunded', 'partially_refunded'];

    public static function reason(User $user): ?string
    {
        if (! Schema::hasTable('commerce_orders')) {
            return null;
        }

        if (Schema::hasTable('commerce_subscriptions') && ! app(DeletionCancellations::class)->settled($user)) {
            return __('Account deletion needs a Commerce review because financial obligations or protected records remain.');
        }

        if (Schema::hasTable('commerce_refunds') && DB::table('commerce_refunds as r')
            ->join('commerce_payments as p', 'p.id', '=', 'r.payment_id')
            ->whereIn('p.order_id', self::orders($user)->select('id'))
            ->where('r.status', 'pending')->exists()) {
            return __('Account deletion needs a Commerce review because financial obligations or protected records remain.');
        }

        if (Schema::hasTable('commerce_reconciliation_items') && DB::table('commerce_reconciliation_items')
            ->whereIn('order_id', self::orders($user)->select('id'))
            ->where('kind', 'late_capture')->where('review_status', 'open')->exists()) {
            return __('Account deletion needs a Commerce review because financial obligations or protected records remain.');
        }

        $blocked = self::orders($user)->where(function ($query) {
            $query->where('legal_hold', true)->orWhereNotIn('status', self::TERMINAL)
                ->orWhere(function ($source) {
                    $source->whereNot(fn ($gateway) => $gateway->where('payment_source', 'gateway')
                        ->whereHas('gatewayAccount', fn ($account) => $account->where('gateway', 'fake')->where('environment', 'sandbox')))
                        ->whereNot(function ($free) {
                            $free->where('payment_source', 'none')->where('status', 'fulfilled_without_payment')
                                ->where('total_minor', 0)->whereNull('gateway_account_id')->whereNull('checkout_ref')->whereNull('paid_at');
                            if (Schema::hasTable('commerce_invoices')) {
                                $free->whereDoesntHave('documents');
                            }
                            if (Schema::hasTable('commerce_payments')) {
                                $free->whereNotExists(fn ($payment) => $payment->selectRaw('1')->from('commerce_payments')
                                    ->whereColumn('commerce_payments.order_id', 'commerce_orders.id'));
                            }
                        });
                });
        })->exists();

        return $blocked ? __('Account deletion needs a Commerce review because financial obligations or protected records remain.') : null;
    }

    /**
     * Run only inside the same transaction as the user deletion, with the member row locked.
     * Bypasses the normal immutable order model solely to remove personal data; financial facts stay.
     */
    public static function anonymize(User $user): void
    {
        if (! Schema::hasTable('commerce_orders')) {
            return;
        }

        $ids = self::orders($user)->lockForUpdate()->pluck('id');
        $reason = self::reason($user);
        if ($reason !== null) {
            throw ValidationException::withMessages(['action' => $reason]);
        }
        if ($ids->isEmpty()) {
            return;
        }
        DB::table('commerce_orders')->whereIn('id', $ids)->where('user_id', $user->id)->update([
            'billing_snapshot' => Crypt::encryptString(json_encode(['anonymized' => true], JSON_THROW_ON_ERROR)),
        ]);
        DB::table('commerce_order_items')->whereIn('order_id', $ids)->where('recipient_user_id', $user->id)->update(['recipient_email' => null]);
        DB::table('commerce_consents')->whereIn('order_id', $ids)->where('user_id', $user->id)->update(['ip_hash' => null]);
        Audit::log('commerce.member_data.anonymized', null, ['orders' => $ids->count()]);
    }

    /** @return Builder<Order> */
    private static function orders(User $user): Builder
    {
        return Order::query()->where(fn ($query) => $query->where('user_id', $user->id)
            ->orWhereHas('items', fn ($items) => $items->where('recipient_user_id', $user->id)));
    }
}
