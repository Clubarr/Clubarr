<?php

namespace App\Commerce\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A post-commit side effect (§3.2 invariant 6, §4.11).
 *
 * @property int $id
 * @property string $kind
 * @property string $key
 * @property array<string, mixed> $payload
 * @property int $attempts
 * @property ?Carbon $next_attempt_at
 * @property string $status pending|done|failed
 * @property ?string $last_error
 */
final class OutboxItem extends Model
{
    protected $table = 'commerce_outbox';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'next_attempt_at' => 'datetime'];
    }
}
