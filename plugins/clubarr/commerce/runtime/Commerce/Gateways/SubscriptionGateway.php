<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\Data\SubscriptionRequest;
use App\Commerce\Gateways\Data\SubscriptionSnapshot;

/**
 * Subscription methods of the gateway contract (revision 4 §3.1), implemented by gateways whose
 * capabilities()->subscriptions is true. Recurring billing stays provider-managed: Clubarr never stores or
 * charges a payment method.
 */
interface SubscriptionGateway
{
    /** Idempotent per request key; the buyer approves at the provider. providerRef is the subscription reference. */
    public function createSubscription(GatewayAccount $account, SubscriptionRequest $request): CheckoutStart;

    public function fetchSubscription(GatewayAccount $account, string $providerRef): SubscriptionSnapshot;

    public function cancelSubscription(GatewayAccount $account, string $providerRef, bool $atPeriodEnd): SubscriptionSnapshot;
}
