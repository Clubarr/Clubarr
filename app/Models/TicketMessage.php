<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ticket_id
 * @property int|null $user_id
 * @property bool $from_staff
 * @property string $body
 * @property string $via web|mail
 * @property Carbon|null $created_at
 */
class TicketMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['body', 'via'];

    protected function casts(): array
    {
        return ['from_staff' => 'boolean'];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
