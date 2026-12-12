<?php

namespace App\Commerce\Gateways;

/** A provider-hosted page where a member manages their payment method (revision 4 UI §3.3; Stripe billing portal). */
interface CustomerPortalGateway
{
    /** A short-lived portal link for the customer behind this provider subscription; throws when it cannot be made. */
    public function portalUrl(GatewayAccount $account, string $providerSubscriptionRef, string $returnUrl): string;
}
