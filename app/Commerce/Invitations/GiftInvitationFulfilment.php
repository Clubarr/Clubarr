<?php

namespace App\Commerce\Invitations;

use App\Commerce\Orders\OrderItem;
use App\Notifications\GiftClaimLink;
use App\Services\SiteMail;
use Illuminate\Support\Facades\Notification;

/**
 * Delivers a gift invitation: bound to the recipient's email hash and mailed only to the recipient; the
 * buyer never sees the code. Matches the agreed FulfilmentHandler contract; off until the dispatcher is merged.
 */
final class GiftInvitationFulfilment
{
    public function __construct(private readonly PaidInvitations $invitations, private readonly GiftClaims $claims) {}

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
            // The recipient gets a claim link (O6), never the invitation code; only its hash is stored.
            $token = $this->claims->issueToken($invitation);
            try {
                app(SiteMail::class)->apply();
            } catch (\Throwable $e) {
                report($e);
            }
            Notification::route('mail', trim((string) $item->recipient_email))->notify(new GiftClaimLink($token, $invitation));
        }
    }
}
