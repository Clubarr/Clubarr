<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A device a member played on, as the media server reported it.
 *
 * @property int $id
 * @property int $user_id
 * @property int $media_server_id
 * @property string $device_key
 * @property string|null $name
 * @property string|null $client
 * @property string|null $platform
 * @property string|null $last_ip
 * @property string|null $last_country
 * @property bool $trusted
 * @property bool $blocked
 * @property int $plays
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property-read User $user
 * @property-read MediaServer $mediaServer
 */
class MemberDevice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['trusted' => 'boolean', 'blocked' => 'boolean', 'plays' => 'integer', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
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

    public static function keyFor(int $serverId, ?string $deviceId, ?string $client, ?string $name): string
    {
        return hash('sha256', $serverId.'|'.($deviceId !== null && $deviceId !== '' ? 'id:'.$deviceId : 'name:'.strtolower((string) $client).'|'.strtolower((string) $name)));
    }
}
