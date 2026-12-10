<?php

namespace App\Commerce\Invitations;

use App\Commerce\Orders\OrderItem;
use App\Models\Invitation;
use App\Models\User;
use App\Services\InvitationMaker;
use App\Services\InvitationProblem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Paid and gift invitations (revision 4 §4.4, F8). One single-use invitation per order item, made from the
 * product's invitation template, with an expiry; own purchases are bound to the buyer, gifts to the
 * recipient's email hash. Redemption still goes through Redeemer/AccessManager (Plex, Jellyfin, Emby, Silo).
 */
final class PaidInvitations
{
    /** How long a bought invitation can be redeemed. */
    public const VALID_DAYS = 30;

    public function __construct(private readonly InvitationMaker $maker) {}

    public static function emailHash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    /** @return array{0: Invitation, 1: ?string} the invitation, and its code when this call made it */
    public function issue(OrderItem $item, string $source): array
    {
        $existing = Invitation::query()->where('order_item_id', $item->id)->first();
        if ($existing !== null) {
            return [$existing, null];
        }
        $order = $item->order;
        $buyer = User::query()->findOrFail($order->user_id);
        $templateId = $order->snapshot['product']['invitation_template_id'] ?? null;
        $template = Invitation::query()->where('id', $templateId)->where('is_template', true)->first()
            ?? throw new InvalidArgumentException('The product\'s invitation template no longer exists.');
        $recipient = $source === 'gift' ? trim((string) $item->recipient_email) : null;
        if ($source === 'gift' && ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false)) {
            throw new InvalidArgumentException('A gift needs a valid recipient email.');
        }

        try {
            return DB::transaction(function () use ($item, $source, $buyer, $template, $recipient): array {
                [$settings, $pivot] = $this->maker->setupOf($template);
                $settings = ['max_uses' => 1, 'expires_at' => now()->addDays(self::VALID_DAYS), 'label' => mb_substr(__('Bought by :name', ['name' => $buyer->name]), 0, 190)] + $settings;
                [$invitation, $code] = $this->maker->create($settings, $pivot, $buyer, byMember: true);
                $invitation->forceFill([
                    'max_uses' => 1, 'source' => $source, 'order_item_id' => $item->id, 'delivery' => $source === 'gift' ? 'email' : 'in_app',
                    'bound_user_id' => $source === 'paid' ? $buyer->id : null,
                    'recipient_email_hash' => $recipient !== null ? self::emailHash($recipient) : null,
                ])->save();

                return [$invitation, $code];
            });
        } catch (QueryException $e) {
            // A parallel run issued it first (unique order_item_id): the order item has its invitation.
            $existing = Invitation::query()->where('order_item_id', $item->id)->first();
            if ($existing === null) {
                throw $e;
            }

            return [$existing, null];
        }
    }

    /** Who may redeem a paid or gift invitation. Ordinary invitations are not affected. */
    public static function assertMayRedeem(Invitation $invitation, ?User $existing, ?array $newAccount): void
    {
        if ($invitation->source === 'paid' && ($existing === null || $existing->id !== $invitation->bound_user_id)) {
            throw new InvitationProblem(__('This invitation was bought for another account. Sign in with that account to use it.'));
        }
        if ($invitation->source === 'gift') {
            $email = $existing !== null ? $existing->email : ($newAccount['email'] ?? '');
            if (! hash_equals((string) $invitation->recipient_email_hash, self::emailHash((string) $email))) {
                throw new InvitationProblem(__('This gift is for someone else. Use the email address the gift was sent to.'));
            }
        }
    }
}
