<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\DisputeSnapshot;
use App\Commerce\Gateways\Data\EvidenceRequest;

/**
 * Provider actions on a dispute (Clubarr-dev #46), separate from the read capability and opt-in. Sandbox only;
 * the dispute must still be awaiting a response before its deadline; idempotency keys where the provider
 * supports them. An ambiguous outcome throws and is never retried blindly: the caller fetches the state fresh.
 * Both return the provider's state fetched after the action. Admin authorisation is the caller's (ChatGPT).
 */
interface DisputeActionsGateway
{
    public function acceptDispute(GatewayAccount $account, string $providerDisputeRef, string $idempotencyKey): DisputeSnapshot;

    public function submitEvidence(GatewayAccount $account, string $providerDisputeRef, EvidenceRequest $evidence, string $idempotencyKey): DisputeSnapshot;
}
