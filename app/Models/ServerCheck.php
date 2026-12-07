<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One check of a media server (every five minutes): whether it answered.
 * For uptime on the status page; kept 90 days.
 *
 * @property int $media_server_id
 * @property bool $up
 * @property Carbon $checked_at
 * @property int|null $response_ms
 * @property string|null $error
 */
class ServerCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['media_server_id', 'up', 'checked_at', 'response_ms', 'error'];

    protected function casts(): array
    {
        return ['up' => 'boolean', 'checked_at' => 'datetime', 'response_ms' => 'integer'];
    }

    /** Percent of checks that answered over the last days, or null without checks. */
    public static function uptime(MediaServer $server, int $days): ?float
    {
        $checks = self::query()->where('media_server_id', $server->id)->where('checked_at', '>=', now()->subDays($days));
        $n = (clone $checks)->count();

        return $n === 0 ? null : round(100 * $checks->where('up', true)->count() / $n, 1);
    }
}
