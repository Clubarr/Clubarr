<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\DisputeSnapshot;

/** Read side of disputes (Clubarr-dev #46): opt-in per gateway; provider actions are a separate interface. */
interface DisputeGateway
{
    public function fetchDispute(GatewayAccount $account, string $providerDisputeRef): DisputeSnapshot;
}
