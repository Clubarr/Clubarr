<?php

namespace App\Commerce\Promotions;

use App\Commerce\Catalogue\Price;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Support\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * F6 Promotion Engine (revision 4 §4.6, O4, R10). evaluate() computes a discount on the server and refuses
 * every invalid case with one generic message. reserve() runs inside the checkout transaction and counts the
 * use with a conditional update, so a cap is never exceeded under parallel checkouts. redeem() on the verified
 * payment; release() when the order expires or fails. Subscriptions (first period) are refused; zero totals are accepted only in the opted-in R6 preview and locked claim paths.
 */
final class Promotions
{
    public const REFUSAL = 'This code is not valid.';

    private const PAID_STATUSES = ['paid', 'fulfilled', 'partially_fulfilled', 'refunded', 'partially_refunded', 'disputed', 'capacity_review'];

    /** With lock=true, the caller must keep the checkout transaction open through reserve(). */
    public function evaluate(string $code, Price $price, int $quantity, User $member, bool $lock = false, bool $zeroTotal = false): PromotionQuote
    {
        $codes = PromotionCode::query()->where('code', PromotionCode::normalise($code))->where('active', true);
        $row = $lock ? $codes->lockForUpdate()->first() : $codes->first();
        $promotion = $row === null ? null : ($lock
            ? Promotion::query()->lockForUpdate()->find($row->promotion_id)
            : $row->promotion);
        $price->loadMissing('product');
        if ($row === null || $promotion === null || ! $this->usable($promotion, $price, $member) || $quantity < 1
            || $price->amount_minor < 1 || $price->amount_minor > intdiv(PHP_INT_MAX, $quantity)) {
            throw new InvalidArgumentException(self::REFUSAL);
        }
        $subtotal = $price->amount_minor * $quantity;
        $discount = $promotion->kind === 'percent'
            ? intdiv($subtotal, 100) * $promotion->value + intdiv(($subtotal % 100) * $promotion->value, 100)
            : min($promotion->value, $subtotal);
        if ($discount < 1 || ($zeroTotal ? ($discount !== $subtotal || $promotion->kind !== 'percent' || $promotion->value !== 100
            || ! config('clubarr.commerce_zero_total') || $price->product->kind !== 'access' || $quantity !== 1) : $discount >= $subtotal)) {
            throw new InvalidArgumentException(self::REFUSAL);
        }

        return new PromotionQuote($promotion->id, $row->id, Money::of($discount, $price->currency), [
            'promotion' => $promotion->public_id, 'name' => $promotion->name, 'code' => $row->code, 'kind' => $promotion->kind, 'value' => $promotion->value,
            'currency' => $promotion->currency, 'first_period_only' => $promotion->first_period_only, 'discount_minor' => $discount,
        ]);
    }

    /** Call inside the checkout transaction, after the order exists. Throws the generic refusal when the cap or limit was reached meanwhile. */
    public function reserve(Order $order, PromotionQuote $quote): void
    {
        DB::transaction(function () use ($order, $quote): void {
            $promotion = Promotion::query()->lockForUpdate()->findOrFail($quote->promotionId);
            if ($order->user_id !== null && $promotion->per_customer_limit !== null
                && $this->uses($promotion->id, $order->user_id) >= $promotion->per_customer_limit) {
                throw new InvalidArgumentException(self::REFUSAL);
            }
            $counted = Promotion::query()->whereKey($promotion->id)->where('active', true)
                ->where(fn ($q) => $q->whereNull('max_redemptions')->orWhereColumn('redeemed_count', '<', 'max_redemptions'))
                ->increment('redeemed_count');
            if ($counted !== 1) {
                throw new InvalidArgumentException(self::REFUSAL);
            }
            PromotionRedemption::query()->create(['promotion_id' => $promotion->id, 'code_id' => $quote->codeId, 'user_id' => $order->user_id,
                'order_id' => $order->id, 'snapshot' => $quote->snapshot, 'status' => 'reserved']);
        });
    }

    /** On the verified payment (SettleCheckout). */
    public function redeem(Order $order): void
    {
        PromotionRedemption::query()->where('order_id', $order->id)->where('status', 'reserved')->update(['status' => 'redeemed', 'updated_at' => now()]);
    }

    /** When the order expires or fails; idempotent, and a redeemed use is never released. */
    public function release(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $redemption = PromotionRedemption::query()->where('order_id', $order->id)->lockForUpdate()->first();
            if ($redemption === null || $redemption->status !== 'reserved') {
                return;
            }
            $redemption->forceFill(['status' => 'released'])->save();
            Promotion::query()->whereKey($redemption->promotion_id)->where('redeemed_count', '>', 0)->decrement('redeemed_count');
        });
    }

    private function usable(Promotion $p, Price $price, User $member): bool
    {
        $product = $price->product;

        return $p->active && ($p->starts_at === null || $p->starts_at->isPast()) && ($p->ends_at === null || $p->ends_at->isFuture())
            && ($p->max_redemptions === null || $p->redeemed_count < $p->max_redemptions)
            && ($p->kind !== 'fixed' || $p->currency === $price->currency)
            && ($p->applies_to === null || $p->applies_to === [] || in_array($price->product_id, $p->applies_to, true))
            // First-period discounts on subscriptions need verified Stripe/PayPal mappings (§4.6); refused until then.
            && $product->kind !== 'subscription' && $price->interval === null
            && ($p->per_customer_limit === null || $this->uses($p->id, $member->id) < $p->per_customer_limit)
            && ($p->audience !== 'new_customers' || $this->newCustomer($member));
    }

    private function uses(int $promotionId, int $userId): int
    {
        return PromotionRedemption::query()->where('promotion_id', $promotionId)->where('user_id', $userId)->whereIn('status', ['reserved', 'redeemed'])->count();
    }

    /** §4.6: no paid order and no subscription in the shop. */
    private function newCustomer(User $member): bool
    {
        return ! Order::query()->where('user_id', $member->id)->whereIn('status', self::PAID_STATUSES)->exists()
            && ! Subscription::query()->where('user_id', $member->id)->where('status', '!=', 'pending')->exists();
    }
}
