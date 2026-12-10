<?php

namespace App\Commerce\Invitations;

use App\Models\Invitation;
use App\Notifications\GiftClaimLink;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Delivers the gift claim mail from the outbox (durable: a failure is retried with backoff). The outbox
 * payload holds only the invitation id; the claim token is made here and only its hash is stored, so a
 * retry issues a fresh link. A mail that was sent is never sent again; claimed or expired gifts are skipped.
 */
final class GiftClaimMailer
{
    public function __construct(private readonly GiftClaims $claims, private readonly SiteSettings $settings) {}

    public function deliver(int $invitationId): void
    {
        $invitation = Invitation::query()->where('source', 'gift')->find($invitationId);
        if ($invitation === null || $invitation->sent_at !== null || $invitation->claimed_at !== null || $invitation->revoked_at !== null
            || ($invitation->expires_at !== null && $invitation->expires_at->isPast())) {
            return;
        }
        $email = $this->claims->recipientEmail($invitation);
        if ($email === '') {
            throw new RuntimeException('The gift has no recipient address.');
        }
        if ($this->settings->get('mail_enabled') !== '1') {
            throw new RuntimeException('Mail is not set up yet; the gift mail will be retried.');
        }
        app(SiteMail::class)->apply();
        $token = $this->claims->issueToken($invitation);
        Notification::route('mail', $email)->notify(new GiftClaimLink($token, $invitation));
        $invitation->forceFill(['sent_at' => now(), 'sent_to' => GiftClaims::mask($email)])->save();
    }
}
