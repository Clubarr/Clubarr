<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One playback: seen live by the collector, or imported.
 *
 * @property int $id
 * @property int $media_server_id
 * @property int|null $user_id
 * @property string $source
 * @property string $session_key
 * @property string|null $remote_user
 * @property string $title
 * @property string|null $show
 * @property string|null $episode
 * @property string|null $media_type
 * @property string|null $poster_ref
 * @property string|null $library
 * @property string|null $client
 * @property string|null $device
 * @property string|null $platform
 * @property string|null $decision
 * @property string|null $transcode_reason
 * @property bool|null $hardware
 * @property string|null $video_codec
 * @property string|null $audio_codec
 * @property int|null $height
 * @property int|null $bitrate_kbps
 * @property int|null $bandwidth_kbps
 * @property int|null $peak_bandwidth_kbps
 * @property int|null $duration_ms
 * @property int|null $position_ms
 * @property int|null $watched_ms
 * @property Carbon $started_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $ended_at
 * @property string|null $ip cleared after the IP retention
 * @property bool|null $local on the server's own network
 * @property string|null $country only with geolocation on
 * @property string|null $device_id
 * @property string|null $control_id the server's handle to stop this playback
 * @property-read MediaServer $mediaServer
 * @property-read User|null $user
 */
class PlaySession extends Model
{
    public const SOURCE_LIVE = 'live';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['hardware' => 'boolean', 'local' => 'boolean', 'height' => 'integer', 'bitrate_kbps' => 'integer', 'bandwidth_kbps' => 'integer', 'peak_bandwidth_kbps' => 'integer',
            'duration_ms' => 'integer', 'position_ms' => 'integer', 'watched_ms' => 'integer',
            'started_at' => 'datetime', 'last_seen_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /**
     * Removes a member's plays: theirs by id, and rows tied to them only by
     * their user name on a server (seen before the account was linked, or
     * imported). Returns how many.
     */
    public static function forget(User $member): int
    {
        $removed = self::query()->where('user_id', $member->id)->delete();
        foreach ($member->serverAccounts()->whereNotNull('remote_username')->get(['media_server_id', 'remote_username']) as $account) {
            $removed += self::query()->where('media_server_id', $account->media_server_id)->whereNull('user_id')
                ->whereRaw('lower(remote_user) = ?', [mb_strtolower((string) $account->remote_username)])->delete();
        }

        return $removed;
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
