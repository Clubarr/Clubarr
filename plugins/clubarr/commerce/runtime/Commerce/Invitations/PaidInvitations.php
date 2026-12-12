<?php

namespace App\Commerce\Invitations;

use App\Commerce\Orders\Order;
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

    /** Read current financial state, never trust the stale invitation or the browser. */
    public static function purchaseAllowsClaim(Invitation $invitation, bool $lock = false): bool
    {
        if (! in_array($invitation->source, ['paid', 'gift'], true)) {
            return true;
        }
        $item = $invitation->orderItem()->first();
        if ($item === null) {
            return false;
        }
        $query = Order::query()->whereKey($item->order_id);
        $order = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($order === null || $order->paid_at === null || $order->legal_hold
            || ! in_array($order->status, ['paid', 'fulfilled'], true)
            || $item->kind !== ($invitation->source === 'paid' ? 'invitation' : 'gift_invitation')) {
            return false;
        }

        return ! DB::table('commerce_refunds as r')->join('commerce_payments as p', 'p.id', '=', 'r.payment_id')
            ->where('p.order_id', $order->id)->whereIn('r.status', ['pending', 'succeeded'])->exists()
            && ! DB::table('commerce_payments')->where('order_id', $order->id)->whereIn('status', ['disputed', 'refunded', 'partially_refunded'])->exists();
    }

    /** Who may redeem a paid or gift invitation. Ordinary invitations are not affected. */
    public static function assertMayRedeem(Invitation $invitation, ?User $existing, ?array $newAccount, bool $lock = false): void
    {
        if (! self::purchaseAllowsClaim($invitation, $lock)) {
            throw new InvitationProblem(__('This purchase needs a payment review before access can be set up.'));
        }
        if ($invitation->source === 'paid' && ($existing === null || $existing->id !== $invitation->bound_user_id)) {
            throw new InvitationProblem(__('This invitation was bought for another account. Sign in with that account to use it.'));
        }
        if ($invitation->source === 'gift') {
            // Proof of the mailbox: only a signed-in account whose email is verified and matches (revision 4 §5.3).
            // A typed address on a new account proves nothing, so new accounts cannot claim a gift; a claim
            // path for unknown recipients is open decision O6 and gifts stay off until it is decided.
            if ($existing === null || $existing->email_verified_at === null) {
                throw new InvitationProblem(__('Sign in with a verified account using the email address the gift was sent to, then open the link again.'));
            }
            if (! hash_equals((string) $invitation->recipient_email_hash, self::emailHash((string) $existing->email))) {
                throw new InvitationProblem(__('This gift is for someone else. Use the email address the gift was sent to.'));
            }
        }
    }
}
