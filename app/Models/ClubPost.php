<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A member's post in the club, or a comment on one (parent_id). Plain text.
 * Hidden by an admin, or by itself after enough reports, until an admin
 * looks at it.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $parent_id
 * @property string $body
 * @property int $reports
 * @property Carbon|null $hidden_at
 * @property Carbon|null $created_at
 */
class ClubPost extends Model
{
    public const HIDE_AFTER_REPORTS = 3;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reports' => 'integer', 'hidden_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> visible comments, oldest first */
    public function comments(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->whereNull('hidden_at')->orderBy('id');
    }

    /** @param Builder<self> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }
}
