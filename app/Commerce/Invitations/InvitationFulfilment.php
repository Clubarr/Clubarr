<?php

namespace App\Commerce\Invitations;

use App\Commerce\Orders\OrderItem;

/**
 * Delivers an invitation bought for the buyer's own use. Matches the agreed FulfilmentHandler contract
 * (Clubarr-dev #19); it is registered with the dispatcher once that is merged, and stays off until then.
 */
final class InvitationFulfilment
{
    public function __construct(private readonly PaidInvitations $invitations) {}

    public function kind(): string
    {
        return 'invitation';
    }

    public function capable(): bool
    {
        return (bool) config('clubarr.commerce_invitation_fulfilment');
    }

    /** Idempotent per order item. */
    public function fulfil(OrderItem $item): void
    {
        $this->invitations->issue($item, 'paid');
    }
}
