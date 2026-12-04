<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone waiting for a seat. Statuses: waiting, invited (an invitation was
 * mailed, valid 48 hours), joined, expired (the invitation was not used).
 *
 * @property int $id
 * @property string $queue_key
 * @property int|null $media_server_id
 * @property int|null $returning_user_id
 * @property int|null $invitation_id
 * @property bool $priority
 * @property Carbon|null $delivery_failed_at
 * @property Carbon|null $queued_at
 * @property-read MediaServer|null $mediaServer
 * @property-read User|null $returningUser
 * @property string $name
 * @property string $email
 * @property string $status
 * @property Carbon|null $invited_at
 * @property-read Invitation|null $invitation
 */
class WaitlistEntry extends Model
{
    protected $fillable = ['name', 'email', 'queue_key', 'media_server_id'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'queued_at' => 'datetime', 'delivery_failed_at' => 'datetime', 'priority' => 'boolean'];
    }

    /** @return BelongsTo<MediaServer, $this> */
    public function mediaServer(): BelongsTo
    {
        return $this->belongsTo(MediaServer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function returningUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returning_user_id');
    }

    /** @return BelongsTo<Invitation, $this> */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }
}
