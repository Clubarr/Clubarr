<?php

namespace App\Commerce\Orders;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Checkout\HostedSandboxPolicy;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayCurrencies;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Membership\AccessDeliveryEligibility;
use App\Commerce\Promotions\PromotionCode;
use App\Commerce\Promotions\Promotions;
use App\Commerce\Support\Money;
use App\Commerce\Tax\PriceQuote;
use App\Commerce\Tax\TaxRates;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Internal one-time sandbox order creation. No public routes or money movement.
 * The separate internal R6 path supports explicitly opted-in zero-total access claims.
 * Subscriptions, gifts and real gateways remain unavailable here.
 */
final class CheckoutOrders
{
    public function __construct(private readonly ConsentVersions $consents, private readonly TaxRates $taxRates, private readonly GatewayRegistry $gateways) {}

    /** Untranslated reason, shared by checkout preview and the locked write path. */
    public static function accountBlockReason(User $member): ?string
    {
        return match (true) {
            (bool) $member->is_admin => 'Preview: staff accounts cannot buy. Use a member account to test a purchase.',
            $member->disabled_at !== null => 'Your member account is disabled. Contact staff before buying.',
            $member->email_verified_at === null => 'Verify your email address before buying.',
            default => null,
        };
    }

    /** @param array<string, string> $accepted */
    public function create(User $buyer, string $priceId, int $quantity, string $accountId, array $accepted, string $requestKey, ?string $ip = null, ?string $promotionCode = null): Order
    {
        return $this->createOrder($buyer, $priceId, $quantity, $accountId, $accepted, $requestKey, $ip, $promotionCode, false);
    }

    /** @param array<string, string> $accepted */
    public function createHostedSandbox(User $buyer, string $priceId, string $accountId, array $accepted, string $requestKey, ?string $ip = null, ?string $promotionCode = null): Order
    {
        return $this->createOrder($buyer, $priceId, 1, $accountId, $accepted, $requestKey, $ip, $promotionCode, false, true);
    }

    /**
     * Internal R6 claim path, only used in ZeroTotalFulfilment's atomic transaction.
     *
     * @param  array<string, string>  $accepted
     */
    public function createZeroTotal(User $buyer, string $priceId, array $accepted, string $requestKey, ?string $ip, string $promotionCode): Order
    {
        if (! config('clubarr.commerce_zero_total') || DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Zero-total claims are unavailable.');
        }

        return $this->createOrder($buyer, $priceId, 1, null, $accepted, $requestKey, $ip, $promotionCode, true);
    }

    /** @param array<string, string> $accepted */
    private function createOrder(User $buyer, string $priceId, int $quantity, ?string $accountId, array $accepted, string $requestKey, ?string $ip, ?string $promotionCode, bool $zeroTotal, bool $hostedSandbox = false): Order
    {
        if ($quantity < 1 || $quantity > 1000 || $requestKey === '' || strlen($requestKey) > 190) {
            throw new InvalidArgumentException('Invalid quantity or request key.');
        }

        $promotionCode = $promotionCode === null ? null : PromotionCode::normalise($promotionCode);
        if ($promotionCode !== null && preg_match('/^[A-Z0-9_-]{3,40}$/', $promotionCode) !== 1) {
            throw new InvalidArgumentException(Promotions::REFUSAL);
        }

        return DB::transaction(function () use ($buyer, $priceId, $quantity, $accountId, $accepted, $requestKey, $ip, $promotionCode, $zeroTotal, $hostedSandbox): Order {
            // Serialize purchase creation with tax settings, and re-read actual settings, not a stale cache.
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            $open = DB::table('settings')->where('key', 'commerce_storefront_open')->lockForUpdate()->value('value');
            $currency = DB::table('settings')->where('key', 'commerce_currency')->lockForUpdate()->value('value');
            $managed = DB::table('settings')->where('key', 'internal_commerce_plugin_setup')->lockForUpdate()->value('value');
            if ($enabled !== '1' || $open !== '1' || ($managed === '1' && ! app(CommerceMode::class)->setupPluginActive())) {
                throw new InvalidArgumentException('The storefront is closed.');
            }
            $member = User::query()->lockForUpdate()->findOrFail($buyer->id);
            if (($reason = self::accountBlockReason($member)) !== null) {
                throw new InvalidArgumentException($reason);
            }
            $account = $zeroTotal ? null : GatewayAccount::query()->where('public_id', $accountId)->lockForUpdate()->first();
            if (! $zeroTotal && ($account === null || ! $account->enabled || ($hostedSandbox ? ! HostedSandboxPolicy::accountAllowed($account) || ! HostedSandboxPolicy::memberAllowed($member) : $account->gateway !== 'fake') || $account->environment !== 'sandbox'
                || ! in_array($account->gateway, $this->gateways->available(), true))) {
                throw new InvalidArgumentException('No supported sandbox gateway is available.');
            }
            $key = hash('sha256', $member->id.':'.$requestKey);
            $existing = Order::query()->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                $item = $existing->items()->firstOrFail();
                if ($existing->user_id !== $member->id || $existing->gateway_account_id !== $account?->id
                    || $existing->payment_source !== ($zeroTotal ? 'none' : 'gateway')
                    || $item->quantity !== $quantity || ($existing->snapshot['price']['public_id'] ?? null) !== $priceId
                    || ($existing->snapshot['promotion']['code'] ?? null) !== $promotionCode
                    || ($zeroTotal ? $existing->status !== 'fulfilled_without_payment' : (! in_array($existing->status, ['pending', 'requires_action'], true)
                        || $existing->expires_at === null || $existing->expires_at->isPast()))) {
                    throw new InvalidArgumentException('This request key cannot be reused.');
                }

                return $existing;
            }

            $price = Price::query()->where('public_id', $priceId)->lockForUpdate()->first();
            if ($price === null || ! $price->active || $price->currency !== $currency) {
                throw new InvalidArgumentException('Price is not available.');
            }
            $product = Product::query()->lockForUpdate()->findOrFail($price->product_id);
            if (! $product->active || $product->archived_at !== null || $product->visible === 'hidden'
                || ! in_array($product->kind, ['access', 'credits'], true)
                || ($product->kind !== 'credits' && $quantity !== 1)
                || ($hostedSandbox && ($product->kind !== 'access' || $price->interval !== null || $price->trial_days > 0))
                || ($zeroTotal && ($product->kind !== 'access' || $price->interval !== null || $price->trial_days > 0))) {
                throw new InvalidArgumentException('Product is not available in this checkout.');
            }
            if (($reason = AccessDeliveryEligibility::purchaseBlockReason($member, $product->kind)) !== null) {
                throw new InvalidArgumentException($reason);
            }
            $price->setRelation('product', $product);
            $this->checkEligibility($member, $product, $quantity);
            $profile = BillingProfile::query()->where('user_id', $member->id)->lockForUpdate()->first();
            if ($profile === null || trim($profile->name) === '') {
                throw new InvalidArgumentException('A billing profile is required.');
            }
            $versions = $this->consents->current(lock: true);
            $promotions = app(Promotions::class);
            $promotion = $promotionCode === null ? null : $promotions->evaluate($promotionCode, $price, $quantity, $member, lock: true, zeroTotal: $zeroTotal);
            $quote = PriceQuote::calculate($price, $quantity, $promotion === null ? Money::of(0, $price->currency) : $promotion->discount, $profile->country, now()->toDateString(), $this->taxRates);
            $snapshot = $price->snapshot();
            if ($hostedSandbox && $account !== null) {
                $snapshot['hosted_sandbox'] = ['account' => $account->public_id, 'merchant' => $account->merchant_ref];
            }
            if ($promotion !== null) {
                $snapshot['promotion'] = $promotion->snapshot;
            }
            if ($zeroTotal ? ($promotion === null || $quote->total->minor !== 0) : ! GatewayCurrencies::supports($account, $quote->total, true)) {
                throw new InvalidArgumentException('The gateway cannot accept this amount or currency.');
            }

            $order = Order::query()->create([
                'user_id' => $member->id, 'status' => 'pending', 'payment_source' => $zeroTotal ? 'none' : 'gateway',
                'billing_snapshot' => $profile->snapshot(), 'tax_snapshot' => $quote->taxSnapshot, 'snapshot' => $snapshot,
                'currency' => $quote->total->currency, 'subtotal_minor' => $quote->subtotal->minor,
                'discount_minor' => $quote->discount->minor, 'tax_minor' => $quote->tax?->minor, 'total_minor' => $quote->total->minor,
                'gateway_account_id' => $account?->id, 'idempotency_key' => $key, 'expires_at' => now()->addHour(),
            ]);
            $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => $quantity,
                'unit_minor' => $price->amount_minor, 'kind' => $product->kind]);
            $this->consents->record($order, $accepted, $versions, $ip);
            if ($promotion !== null) {
                $promotions->reserve($order, $promotion);
            }

            return $order;
        }, 3);
    }

    private function checkEligibility(User $member, Product $product, int $quantity): void
    {
        $rules = $product->eligibility ?? [];
        $audience = $rules['audience'] ?? 'all';
        if (! in_array($audience, ['all', 'new', 'existing'], true)) {
            throw new InvalidArgumentException('Invalid product audience.');
        }

        // Existing means a member with a provisioned account or prior completed purchase.
        // A newly registered member without either may use new-member offers.
        if ($audience !== 'all') {
            $existing = $member->serverAccounts()->exists()
                || Order::query()->where('user_id', $member->id)->whereIn('status', [
                    'paid', 'fulfilled', 'partially_fulfilled', 'fulfilled_without_payment',
                    'refunded', 'partially_refunded', 'disputed',
                ])->exists();
            if (($audience === 'existing') !== $existing) {
                throw new InvalidArgumentException('This product is not available to this member.');
            }
            // Prevent multiple pending checkouts for a new-member offer.
            if ($audience === 'new' && Order::query()->where('user_id', $member->id)->whereIn('status', Order::OPEN_STATUSES)->exists()) {
                throw new InvalidArgumentException('Finish your existing order before starting another new-member offer.');
            }
        }

        $groups = $rules['groups'] ?? [];
        if (! is_array($groups) || ($groups !== [] && ! $member->groups()->whereIn('member_groups.id', $groups)->exists())) {
            throw new InvalidArgumentException('This product is not available to this member.');
        }
        $limit = $rules['max_per_member'] ?? null;
        if ($limit !== null) {
            $used = OrderItem::query()->where('product_id', $product->id)
                ->whereHas('order', fn ($query) => $query->where('user_id', $member->id)->whereNotIn('status', ['expired', 'failed']))
                ->sum('quantity');
            if ($quantity > (int) $limit - (int) $used) {
                throw new InvalidArgumentException('The purchase limit for this product has been reached.');
            }
        }
    }
}
