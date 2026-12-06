<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A newsletter to the members who want it (users.newsletter).
 *
 * @property int $id
 * @property string $subject
 * @property string $body
 * @property bool $include_new
 * @property string $status draft | scheduled | sending | sent
 * @property Carbon|null $send_at
 * @property Carbon|null $sent_at
 * @property int|null $send_cursor the last member sent to (SendLease)
 * @property int $recipients
 * @property int|null $created_by
 */
class Newsletter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['include_new' => 'boolean', 'send_at' => 'datetime', 'sent_at' => 'datetime', 'recipients' => 'integer', 'send_lease_until' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return ['draft' => __('Draft'), 'scheduled' => __('Scheduled'), 'sending' => __('Sending'), 'sent' => __('Sent')];
    }
}
