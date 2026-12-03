<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A title a member wishes for; other members vote for it.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $title
 * @property string|null $note
 * @property string $status open | added | declined
 * @property string|null $answer
 * @property int $votes
 * @property-read MediaRequest|null $mediaRequest
 * @property array|null $catalog
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 */
class Wish extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['catalog' => 'array', 'votes' => 'integer', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'wish_votes');
    }

    /** @return HasOne<MediaRequest, $this> */
    public function mediaRequest(): HasOne
    {
        return $this->mediaRequests()->one()->latestOfMany();
    }

    /** @return HasMany<MediaRequest, $this> */
    public function mediaRequests(): HasMany
    {
        return $this->hasMany(MediaRequest::class);
    }

    public function requestInProgress(): bool
    {
        return in_array($this->mediaRequest?->status, MediaRequest::ACTIVE, true);
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return ['open' => __('Wished'), 'added' => __('Added'), 'declined' => __('Not this time')];
    }
}
