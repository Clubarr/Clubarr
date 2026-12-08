<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An observed admin-channel delivery job, with no message or destination.
 *
 * @property string $id
 * @property string $channel
 * @property string $status
 * @property int $attempts
 * @property Carbon|null $updated_at
 */
final class AlertDelivery extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'channel', 'status', 'attempts'];

    protected function casts(): array
    {
        return ['attempts' => 'integer'];
    }
}
