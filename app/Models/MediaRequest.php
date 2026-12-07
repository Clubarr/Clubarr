<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's Seerr or direct Sonarr/Radarr request and its quota usage.
 *
 * @property string $type movie|tv
 * @property int $tmdb_id
 * @property string $title
 * @property int $id
 * @property int $user_id
 * @property int|null $wish_id
 * @property string|null $submission_key
 * @property int|null $media_server_id
 * @property int|null $playback_server_id
 * @property int|null $arr_title_id
 * @property string|null $server_name
 * @property int|null $season_number
 * @property list<int>|null $episode_numbers
 * @property list<int>|null $imported_episodes
 * @property list<int>|null $playable_episodes
 * @property bool $email_when_ready
 * @property Carbon|null $ready_at
 * @property Carbon|null $ready_read_at
 * @property int $cost
 * @property int $fulfilled_units
 * @property int $refunded_units
 * @property string|null $status
 * @property string|null $last_error
 * @property Carbon $created_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $next_check_at
 * @property int|null $seerr_request_id
 * @property-read MediaServer|null $mediaServer
 * @property-read User $user
 */
class MediaRequest extends Model
{
    public const UPDATED_AT = null;

    public const ACTIVE = ['queued', 'processing', 'partial'];

    public const AWAITING_PLAYBACK = ['available', 'expired'];

    /** Ended without the title: it can be asked for again, and it says nothing about what the club wants. */
    public const CLOSED = ['declined', 'cancelled', 'expired'];

    protected $fillable = ['user_id', 'wish_id', 'submission_key', 'type', 'tmdb_id', 'title', 'media_server_id', 'arr_title_id', 'server_name',
        'season_number', 'episode_numbers', 'cost', 'fulfilled_units', 'refunded_units', 'status', 'expires_at', 'next_check_at',
        'imported_episodes', 'playable_episodes', 'email_when_ready', 'ready_at', 'ready_read_at', 'last_error', 'seerr_request_id'];

    protected function casts(): array
    {
        return [
            'wish_id' => 'integer', 'seerr_request_id' => 'integer',
            'tmdb_id' => 'integer', 'arr_title_id' => 'integer', 'season_number' => 'integer', 'episode_numbers' => 'array',
            'imported_episodes' => 'array', 'playable_episodes' => 'array', 'email_when_ready' => 'boolean',
            'ready_at' => 'datetime', 'ready_read_at' => 'datetime',
            'cost' => 'integer', 'fulfilled_units' => 'integer', 'refunded_units' => 'integer',
            'created_at' => 'datetime', 'expires_at' => 'datetime', 'next_check_at' => 'datetime',
        ];
    }

    /** Radarr and Seerr use TMDB movie IDs; only direct series use TVDB IDs. */
    public static function idKind(string $type, bool $direct): string
    {
        return $type === 'tv' && $direct ? 'tvdb' : 'tmdb';
    }

    /** @return BelongsTo<MediaServer, $this> */
    public function mediaServer(): BelongsTo
    {
        return $this->belongsTo(MediaServer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
