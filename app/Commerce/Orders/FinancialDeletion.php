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

        $blocked = self::orders($user)->where(function ($query) {
            $query->where('legal_hold', true)->orWhereNotIn('status', self::TERMINAL)
                ->orWhere('payment_source', '!=', 'gateway')
                ->orWhereDoesntHave('gatewayAccount', fn ($account) => $account->where('gateway', 'fake')->where('environment', 'sandbox'));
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
