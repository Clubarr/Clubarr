<?php

namespace App\Commerce\Invitations;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Gift claims (O6, approved 2026-12-10): the claim link carries a random token whose hash is stored on the
 * invitation; only the recipient gets the link. Claiming needs a signed-in account with the verified
 * recipient email; then the existing /join flow provisions Plex, Jellyfin, Emby or Silo.
 */
final class GiftClaims
{
    public const TOKEN_PATTERN = '[A-Za-z0-9]{48}';

    public function issueToken(Invitation $invitation): string
    {
        $token = Str::random(48);
        $invitation->forceFill(['claim_token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public function find(string $token): ?Invitation
    {
        return Invitation::query()->where('source', 'gift')->where('claim_token_hash', hash('sha256', $token))->first();
    }

    /** The recipient address as the buyer entered it (from the encrypted order item). */
    public function recipientEmail(Invitation $invitation): string
    {
        return trim((string) $invitation->orderItem?->recipient_email);
    }

    /** invalid | claimed | expired | unavailable | sign_in | verify | wrong_account | ready */
    public function state(?Invitation $invitation, ?User $user): string
    {
        return match (true) {
            $invitation === null => 'invalid',
            $invitation->claimed_at !== null || $invitation->uses >= max(1, (int) $invitation->max_uses) => 'claimed',
            $invitation->revoked_at !== null || ($invitation->expires_at !== null && $invitation->expires_at->isPast()) => 'expired',
            ! PaidInvitations::purchaseAllowsClaim($invitation) => 'unavailable',
            $user === null => 'sign_in',
            ! hash_equals((string) $invitation->recipient_email_hash, PaidInvitations::emailHash((string) $user->email)) => 'wrong_account',
            $user->email_verified_at === null => 'verify',
            default => 'ready',
        };
    }

    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', trim($email), 2), 2, '');

        return $domain === '' ? '' : mb_substr($local, 0, 1).str_repeat('*', max(1, mb_strlen($local) - 1)).'@'.$domain;
    }
}
