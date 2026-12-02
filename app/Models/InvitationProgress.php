<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person's way through an invitation (see App\Services\InvitationProgress).
 *
 * @property int $id
 * @property int $invitation_id
 * @property int|null $user_id
 * @property bool $own_account
 * @property Carbon|null $opened_at
 * @property Carbon|null $account_at
 * @property Carbon|null $reminded_at
 */
class InvitationProgress extends Model
{
    protected $table = 'invitation_progress';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['own_account' => 'boolean', 'opened_at' => 'datetime', 'account_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<Invitation, $this> */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
