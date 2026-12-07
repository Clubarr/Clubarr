<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $security_event_id
 * @property int|null $user_id
 * @property int|null $access_policy_id
 * @property string $action
 * @property string $status
 * @property string|null $reason
 * @property array<string, mixed>|null $details
 * @property Carbon|null $until
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $reverted_at
 * @property Carbon|null $created_at
 * @property-read SecurityEvent|null $event
 * @property-read User|null $user
 */
class EnforcementAction extends Model
{
    public const DONE = 'done';

    public const MONITOR = 'monitor';

    public const DRY_RUN = 'dry_run';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    public const AWAITING = 'awaiting';

    public const DECLINED = 'declined';

    public const REVERTED = 'reverted';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'until' => 'datetime', 'decided_at' => 'datetime', 'reverted_at' => 'datetime'];
    }

    /** @return BelongsTo<SecurityEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(SecurityEvent::class, 'security_event_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
