<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A problem the monitor found, while it lasts.
 *
 * @property int $id
 * @property string $rule
 * @property string $fingerprint
 * @property string $severity
 * @property string $status
 * @property string $title
 * @property string|null $detail
 * @property array<string, mixed>|null $meta
 * @property int $count
 * @property Carbon $opened_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $acknowledged_at
 * @property int|null $acknowledged_by
 * @property Carbon|null $resolved_at
 */
class Alert extends Model
{
    public const OPEN = 'open';

    public const ACKNOWLEDGED = 'acknowledged';

    public const RESOLVED = 'resolved';

    public const SEVERITIES = ['info', 'warning', 'critical'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'count' => 'integer', 'opened_at' => 'datetime', 'last_seen_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
