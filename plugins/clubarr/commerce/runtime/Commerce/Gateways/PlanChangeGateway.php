<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\PlanChangeRequest;

/**
 * F5-7: scheduled plan changes at renewal. Opt-in per gateway and only for behaviour proven in the sandbox;
 * today only FakeGateway implements it (Stripe and PayPal stay unsupported until verified, contract rev. 2).
 */
interface PlanChangeGateway
{
    /** Returns the provider's reference for the scheduled change; throws when the provider did not confirm. */
    public function scheduleChange(GatewayAccount $account, string $providerSubscriptionRef, PlanChangeRequest $request): string;

    /** Throws when the provider did not confirm the cancellation. */
    public function cancelChange(GatewayAccount $account, string $providerSubscriptionRef, string $providerChangeRef): void;
}
