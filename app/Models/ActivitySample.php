<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Streams on one server at one collection tick.
 *
 * @property int $id
 * @property int $media_server_id
 * @property Carbon $sampled_at
 * @property int $streams
 * @property int $transcodes
 * @property int $direct_streams
 * @property int $direct_plays
 * @property int $bandwidth_kbps
 */
class ActivitySample extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sampled_at' => 'datetime', 'streams' => 'integer', 'transcodes' => 'integer', 'direct_streams' => 'integer', 'direct_plays' => 'integer', 'bandwidth_kbps' => 'integer'];
    }
}
