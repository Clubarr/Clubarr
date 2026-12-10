<?php

namespace App\Commerce\Invitations;

use App\Commerce\Fulfilment\FulfilmentHandler;
use App\Commerce\Orders\OrderItem;

/**
 * Delivers an invitation bought for the buyer's own use (shared FulfilmentHandler). It is activated by
 * adding it to FulfilmentRegistry together with the checkout kinds; until then nothing of this kind is sold.
 */
final class InvitationFulfilment implements FulfilmentHandler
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
