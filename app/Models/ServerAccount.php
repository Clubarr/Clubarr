<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Services\Access\AccessCoordinator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's user on one media server.
 *
 * @property int $id
 * @property Carbon|null $inactive_warned_at
 * @property Carbon|null $inactive_paused_at
 * @property Carbon|null $inactivity_grace_until
 * @property int $user_id
 * @property int $media_server_id
 * @property string|null $remote_id
 * @property string|null $remote_username
 * @property AccountStatus $status
 * @property array<int, string>|null $library_ids
 * @property bool $library_access_known
 * @property string|null $claim_url
 * @property string|null $claim_id
 * @property-read MediaServer $mediaServer
 * @property-read User $user
 */
class ServerAccount extends Model
{
    protected $fillable = ['user_id', 'media_server_id', 'invitation_id', 'remote_id', 'remote_username', 'status', 'library_ids', 'library_access_known', 'claim_url', 'claim_id'];

    protected $hidden = ['claim_url'];

    protected static function booted(): void
    {
        static::saving(function (self $account) {
            if ($account->isDirty(['user_id', 'media_server_id', 'remote_id', 'remote_username', 'library_ids', 'library_access_known', 'status'])) {
                foreach (array_unique([$account->user_id, $account->getOriginal('user_id')]) as $id) {
                    if ($id !== null) {
                        AccessCoordinator::legacy((int) $id);
                    }
                }
            }
        });
        static::deleting(fn (self $account) => AccessCoordinator::legacy($account->user_id));
    }

    protected function casts(): array
    {
        return [
            'inactive_warned_at' => 'datetime',
            'inactive_paused_at' => 'datetime',
            'inactivity_grace_until' => 'datetime',
            'status' => AccountStatus::class,
            'library_ids' => 'array',
            'library_access_known' => 'boolean',
            'claim_url' => 'encrypted',
        ];
    }

    public function knowsLibraryAccess(): bool
    {
        return $this->library_access_known || $this->invitation_id !== null || $this->library_ids !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<MediaServer, $this> */
    public function mediaServer(): BelongsTo
    {
        return $this->belongsTo(MediaServer::class);
    }

    /** @return BelongsTo<Invitation, $this> */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }
}
