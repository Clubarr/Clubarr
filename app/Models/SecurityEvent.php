<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int|null $access_policy_id
 * @property int|null $media_server_id
 * @property string $type violation | sharing | device | login
 * @property string|null $rule
 * @property string $severity
 * @property int $risk
 * @property string $status open | acknowledged | resolved | dismissed
 * @property string $fingerprint
 * @property string $title
 * @property array<string, mixed>|null $details
 * @property int $count
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property string|null $note
 * @property-read User|null $user
 * @property-read AccessPolicy|null $policy
 */
class SecurityEvent extends Model
{
    public const OPEN = 'open';

    public const ACKNOWLEDGED = 'acknowledged';

    public const RESOLVED = 'resolved';

    public const DISMISSED = 'dismissed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'risk' => 'integer', 'count' => 'integer', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'handled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<AccessPolicy, $this> */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(AccessPolicy::class, 'access_policy_id');
    }

    /** @return HasMany<EnforcementAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(EnforcementAction::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::OPEN, self::ACKNOWLEDGED], true);
    }
}
