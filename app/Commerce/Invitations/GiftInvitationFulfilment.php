<?php

namespace App\Commerce\Invitations;

use App\Commerce\Orders\OrderItem;
use App\Services\InvitationMaker;

/**
 * Delivers a gift invitation: bound to the recipient's email hash and mailed only to the recipient; the
 * buyer never sees the code. Matches the agreed FulfilmentHandler contract; off until the dispatcher is merged.
 */
final class GiftInvitationFulfilment
{
    public function __construct(private readonly PaidInvitations $invitations, private readonly InvitationMaker $maker) {}

    public function kind(): string
    {
        return 'gift_invitation';
    }

    public function capable(): bool
    {
        return (bool) config('clubarr.commerce_invitation_fulfilment');
    }

    /** Idempotent per order item: the mail goes out only when this call issued the invitation. */
    public function fulfil(OrderItem $item): void
    {
        [$invitation, $code] = $this->invitations->issue($item, 'gift');
        if ($code !== null) {
            $this->maker->send($invitation, $code, trim((string) $item->recipient_email), null, $item->order->buyer);
        }
    }
}
