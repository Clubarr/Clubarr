<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One server's day, for long ranges.
 *
 * @property int $id
 * @property Carbon $date
 * @property int $media_server_id
 * @property int $plays
 * @property int $watched_ms
 * @property int $users
 * @property int $peak_streams
 * @property int $transcodes
 * @property int $direct_streams
 * @property int $direct_plays
 * @property int $peak_bandwidth_kbps
 */
class ActivityDaily extends Model
{
    protected $table = 'activity_daily';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'plays' => 'integer', 'watched_ms' => 'integer', 'users' => 'integer', 'peak_streams' => 'integer', 'transcodes' => 'integer',
            'direct_streams' => 'integer', 'direct_plays' => 'integer', 'peak_bandwidth_kbps' => 'integer'];
    }
}
