<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A mail Clubarr sent. The words are stored encrypted, and only for mails
 * without private links (see MailLog); removed after the days set.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $to
 * @property string $subject
 * @property string|null $kind
 * @property string|null $html
 * @property string|null $text
 * @property Carbon|null $created_at
 */
class SentMail extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['html' => 'encrypted', 'text' => 'encrypted'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            null, '' => __('Other'),
            'NewsletterMail' => __('Newsletter'),
            'TicketNote' => __('Ticket'),
            'Welcome' => __('Welcome'),
            'InvitationLink', 'WaitlistInvitation' => __('Invitation'),
            'ResetPassword' => __('Password link'),
            'NewSignIn' => __('New sign-in'),
            'AccessEndingSoon', 'AccessEnded' => __('Access'),
            'RenewalReminder' => __('Billing'),
            'MemberNote', 'MemberMessage', 'PlainNote' => __('Message'),
            'WeeklyNew' => __('New this week'),
            default => $this->kind,
        };
    }
}
