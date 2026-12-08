<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A private member inbox entry; words are encrypted at rest.
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind
 * @property string $title
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $read_at
 */
final class MemberNotice extends Model
{
    protected $fillable = ['user_id', 'kind', 'title', 'body', 'read_at'];

    protected $hidden = ['title', 'body'];

    protected function casts(): array
    {
        return ['title' => 'encrypted', 'body' => 'encrypted', 'read_at' => 'datetime'];
    }
}
