<?php

namespace App\Commerce\Catalogue;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayCurrencies;
use Illuminate\Support\Collection;

/**
 * Whether a product can be sold right now, and if not, why. One policy for the admin readiness
 * badges, the storefront and the checkout pages. CheckoutOrders enforces the same rules again.
 */
final class ProductAvailability
{
    /** Kinds whose purchase the checkout accepts (CheckoutOrders). Others wait for their engines (F5, F8). */
    public const CHECKOUT_KINDS = ['access', 'credits'];

    /**
     * Whether a purchase of this kind is actually delivered on this installation. A paid order is never
     * the same as delivery, so a kind that cannot be delivered is not sold.
     */
    public function deliverable(string $kind): bool
    {
        return match ($kind) {
            // F2 sandbox access delivery (FulfilAccessOrder) runs only together with the test gateway.
            'access' => (bool) config('clubarr.commerce_sandbox_fulfilment') && (bool) config('clubarr.commerce_fake_gateway'),
            default => false, // credits: F7 credit engine; invitations and gifts: F8; subscriptions: F5
        };
    }

    /**
     * @return list<array{code: string, message: string}>
     */
    public function reasons(Product $product, ?string $currency = null, ?GatewayAccount $account = null): array
    {
        $reasons = [];
        if ($product->archived_at !== null) {
            $reasons[] = $this->reason('archived', __('The product is archived.'));
        } elseif (! $product->active) {
            $reasons[] = $this->reason('inactive', __('The product is inactive.'));
        }
        if ($product->visible === 'hidden') {
            $reasons[] = $this->reason('hidden', __('Hidden products are not shown in the store.'));
        }
        if (! in_array($product->kind, self::CHECKOUT_KINDS, true)) {
            $reasons[] = $this->reason('unsupported_kind', __(':type products cannot be sold yet.', ['type' => self::kindLabel($product->kind)]));
        } elseif (! $this->deliverable($product->kind)) {
            $reasons[] = $this->reason('no_delivery', __(':type purchases cannot be delivered yet.', ['type' => self::kindLabel($product->kind)]));
        }
        if ($product->exists && $currency !== null) {
            $prices = $product->prices()->where('active', true)->where('currency', $currency)->get();
            if ($prices->isEmpty()) {
                $reasons[] = $this->reason('no_price', __('Add an active price in :currency.', ['currency' => $currency]));
            } elseif ($this->sellable($prices, $account)->isEmpty()) {
                $reasons[] = $this->reason('gateway', __('No enabled gateway accepts this price (currency or minimum amount).'));
            }
        }

        return $reasons;
    }

    /**
     * Active prices in the shop currency that the gateway account accepts for one-time payment.
     *
     * @param  Collection<int, Price>  $prices
     * @return Collection<int, Price>
     */
    public function sellable(Collection $prices, ?GatewayAccount $account): Collection
    {
        return $account === null ? collect() : $prices->filter(fn (Price $p) => GatewayCurrencies::supports($account, $p->money(), true))->values();
    }

    public static function kindLabel(string $kind): string
    {
        return match ($kind) {
            'access' => __('Access pass'),
            'subscription' => __('Subscription'),
            'credits' => __('Request credits'),
            'invitation' => __('Invitation'),
            'gift_invitation' => __('Gift invitation'),
            default => $kind,
        };
    }

    /** @return array{code: string, message: string} */
    private function reason(string $code, string $message): array
    {
        return ['code' => $code, 'message' => $message];
    }
}
