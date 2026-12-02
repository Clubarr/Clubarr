<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A conversation with a member, or with someone who applied (a guest, who
 * reads and answers through a private link; only its hash is kept).
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $access_request_id
 * @property string|null $guest_name
 * @property string|null $guest_email
 * @property int|null $media_server_id
 * @property string $category
 * @property string $priority low|normal|high
 * @property string $status open|answered|closed
 * @property string $subject
 * @property int|null $assigned_to
 * @property Carbon|null $last_activity_at
 * @property-read User|null $user
 */
class Ticket extends Model
{
    public const PRIORITIES = ['low', 'normal', 'high'];

    protected $fillable = ['media_server_id', 'category', 'priority', 'subject'];

    protected $hidden = ['guest_token_hash'];

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime'];
    }

    /** @return array<string, string> */
    public static function categories(): array
    {
        return [
            'playback' => __('Something won\'t play'),
            'subtitles' => __('Subtitles or sound'),
            'account' => __('Account or sign-in'),
            'wish' => __('A wish or an idea'),
            'application' => __('Application'),
            'other' => __('Something else'),
        ];
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return ['open' => __('Waits for us'), 'answered' => __('Answered'), 'closed' => __('Closed')];
    }

    /** @return array<string, string> */
    public static function priorities(): array
    {
        return ['low' => __('Low'), 'normal' => __('Normal'), 'high' => __('High')];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<MediaServer, $this> */
    public function mediaServer(): BelongsTo
    {
        return $this->belongsTo(MediaServer::class);
    }

    /** @return BelongsTo<AccessRequest, $this> */
    public function accessRequest(): BelongsTo
    {
        return $this->belongsTo(AccessRequest::class);
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function who(): string
    {
        return $this->user->name ?? ($this->guest_name ?: __('Someone'));
    }

    public function email(): ?string
    {
        return $this->user->email ?? $this->guest_email;
    }

    /** A new private link for the guest; returns the token (only its hash is kept). */
    public function newGuestToken(): string
    {
        $token = Str::random(40);
        $this->guest_token_hash = hash('sha256', $token);

        return $token;
    }

    public static function findByGuestToken(string $token): ?self
    {
        return preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 ? self::where('guest_token_hash', hash('sha256', $token))->first() : null;
    }

    /** "[#12-ab12cd34]": put in mail subjects so a reply by mail finds its ticket (see MailInbox). */
    public function mailTag(): string
    {
        return '[#'.$this->id.'-'.substr(hash_hmac('sha256', 'ticket:'.$this->id, (string) config('app.key')), 0, 8).']';
    }

    public static function findByMailTag(string $subject): ?self
    {
        if (preg_match('/\[#(\d{1,10})-([0-9a-f]{8})\]/', $subject, $m) !== 1) {
            return null;
        }
        $ticket = self::find((int) $m[1]);

        return $ticket !== null && hash_equals(substr(hash_hmac('sha256', 'ticket:'.$ticket->id, (string) config('app.key')), 0, 8), $m[2]) ? $ticket : null;
    }
}
