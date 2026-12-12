<?php

namespace App\Commerce\Invitations;

use App\Commerce\Fulfilment\FulfilmentHandler;
use App\Commerce\Orders\OrderItem;
use App\Commerce\Support\Outbox;

/**
 * Delivers a gift invitation: bound to the recipient's email hash; the claim link (O6) goes only to the
 * recipient, the buyer never sees the code. Shared FulfilmentHandler, activated through FulfilmentRegistry.
 */
final class GiftInvitationFulfilment implements FulfilmentHandler
{
    public function __construct(private readonly PaidInvitations $invitations, private readonly Outbox $outbox) {}

    public function kind(): string
    {
        return 'gift_invitation';
    }

    public function capable(): bool
    {
        return (bool) config('clubarr.commerce_invitation_fulfilment');
    }

    /** Idempotent per order item. The claim mail is queued durably (outbox, unique per invitation), never sent inline. */
    public function fulfil(OrderItem $item): void
    {
        [$invitation] = $this->invitations->issue($item, 'gift');
        $this->outbox->add('commerce.gift_claim_mail', 'commerce.gift_claim_mail:'.$invitation->id, ['invitation' => $invitation->id]);
    }
}
