<?php

namespace App\Commerce\Checkout;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Orders\CheckoutOrders;
use App\Commerce\Orders\Order;
use App\Commerce\Security\CheckoutAbuse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Starts a checkout (revision 4 §3.2, §5.1): one transaction holds the buyer lock while the pending
 * limit is checked, the order is created (F1c CheckoutOrders: server price, tax, consents) and capacity
 * is reserved. The gateway is called after commit, idempotently per order, so no lock waits on a provider.
 */
final class StartCheckout
{
    /** Gateways the checkout and delivery accept today (CheckoutOrders, F2): FakeGateway only until they support Stripe. */
    public const CHECKOUT_GATEWAYS = ['fake'];

    /** Capacity stays reserved a little longer than the order, so a late provider confirmation still finds it. */
    private const RESERVATION_MARGIN_MINUTES = 15;

    public function __construct(
        private readonly CheckoutOrders $orders,
        private readonly CheckoutAbuse $abuse,
        private readonly CapacityReservations $capacity,
        private readonly GatewayRegistry $gateways,
    ) {}

    /** The account a new checkout uses: enabled, available on this installation, accepting the shop currency. */
    public function account(string $currency): ?GatewayAccount
    {
        return GatewayAccount::query()->where('enabled', true)->whereIn('gateway', array_intersect($this->gateways->available(), self::CHECKOUT_GATEWAYS))
            ->whereHas('currencies', fn ($q) => $q->where('currency', $currency)->where('one_time', true))->orderBy('id')->first();
    }

    /**
     * @param  array<string, string>  $accepted
     *
     * @throws InvalidArgumentException with a message safe to show the buyer
     */
    public function start(User $buyer, string $priceId, int $quantity, array $accepted, string $requestKey, ?string $ip, string $currency, ?string $promotionCode = null): Order
    {
        $account = $this->account($currency) ?? throw new InvalidArgumentException('Payments are not available right now.');

        $order = $this->reserve($buyer, $priceId, $quantity, $accepted, $requestKey, $ip, $account, $promotionCode);

        if ($order->checkout_ref === null) {
            $start = $this->createAtGateway($order);
            Order::query()->whereKey($order->id)->whereNull('checkout_ref')->update(['checkout_ref' => $start->providerRef]);
            $order->refresh();
        }

        return $order;
    }

    /** @param array<string, string> $accepted */
    public function startHostedSandbox(User $buyer, string $priceId, string $accountId, array $accepted, string $requestKey, ?string $ip, ?string $promotionCode = null): CheckoutStart
    {
        $account = GatewayAccount::query()->where('public_id', $accountId)->first();
        if ($account === null || ! HostedSandboxPolicy::accountAllowed($account) || ! HostedSandboxPolicy::memberAllowed($buyer)) {
            throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
        }
        HostedSandboxPolicy::assertMerchant($account, (string) $account->merchant_ref);
        $order = $this->reserve($buyer, $priceId, 1, $accepted, $requestKey, $ip, $account, $promotionCode, true);
        if (! HostedSandboxPolicy::accountAllowed($order->gatewayAccount) || ! HostedSandboxPolicy::memberAllowed($order->buyer)) {
            throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
        }
        HostedSandboxPolicy::assertOrder($order);
        try {
            $start = $this->createAtGateway($order);
        } catch (\Throwable) {
            throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
        }
        HostedSandboxPolicy::assertRedirect($start->redirectUrl, $start->providerRef, $account->gateway);
        Order::query()->whereKey($order->id)->whereNull('checkout_ref')->whereIn('status', ['pending', 'requires_action'])
            ->update(['checkout_ref' => $start->providerRef]);
        $order->refresh();
        if ($order->checkout_ref !== $start->providerRef || ! in_array($order->status, ['pending', 'requires_action'], true)) {
            throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
        }

        if ($account->gateway === 'paypal') {
            HostedSandboxPolicy::assertOrder($order);
        }

        return $start;
    }

    /** @param array<string, string> $accepted */
    private function reserve(User $buyer, string $priceId, int $quantity, array $accepted, string $requestKey, ?string $ip, GatewayAccount $account, ?string $promotionCode, bool $hostedSandbox = false): Order
    {
        return DB::transaction(function () use ($buyer, $priceId, $quantity, $accepted, $requestKey, $ip, $account, $promotionCode, $hostedSandbox): Order {
            $member = User::query()->lockForUpdate()->findOrFail($buyer->id);
            $retry = Order::query()->where('idempotency_key', hash('sha256', $member->id.':'.$requestKey))->exists();
            if (! $retry) {
                $this->abuse->assertPendingCapacity($member);
            }
            $order = $hostedSandbox
                ? $this->orders->createHostedSandbox($member, $priceId, $account->public_id, $accepted, $requestKey, $ip, $promotionCode)
                : $this->orders->create($member, $priceId, $quantity, $account->public_id, $accepted, $requestKey, $ip, $promotionCode);
            if (! $retry) {
                foreach ($order->items as $item) {
                    if (! $this->capacity->reserve($item, $order->expires_at->copy()->addMinutes(self::RESERVATION_MARGIN_MINUTES))) {
                        throw new InvalidArgumentException('This product is sold out.');
                    }
                }
            }

            return $order;
        }, 3);
    }

    private function createAtGateway(Order $order): CheckoutStart
    {
        $account = $order->gatewayAccount;

        return $this->gateways->get($account->gateway)->createCheckout($account, new CheckoutRequest(
            $order->public_id, $order->totalMoney(), (string) ($order->snapshot['product']['name'] ?? 'Order'),
            route('filament.app.store.return', $order), route('filament.app.store.index'), 'order:'.$order->public_id,
        ));
    }
}
