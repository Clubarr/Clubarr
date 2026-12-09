<?php

namespace App\Commerce\Membership;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;

/**
 * An independent access grant. The source is not proof of payment; provider
 * grants must be created only by a future verified fulfilment service.
 *
 * @property int $id
 * @property ?int $user_id
 * @property string $source
 * @property string $source_ref
 * @property ?int $invitation_template_id
 * @property Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property string $status
 * @property ?string $ended_reason
 * @property ?int $created_by
 */
final class Entitlement extends Model
{
    public const SOURCES = ['complimentary', 'manual_paid', 'invitation', 'order', 'subscription', 'zero_total', 'gift', 'trial', 'automation', 'legacy'];

    public const STATUSES = ['active', 'grace', 'suspended', 'ended', 'revoked'];

    protected $table = 'member_entitlements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::saving(function (self $grant): void {
            if (! in_array($grant->source, self::SOURCES, true) || ! in_array($grant->status, self::STATUSES, true)
                || trim($grant->source_ref) === '' || strlen($grant->source_ref) > 190) {
                throw new InvalidArgumentException('Invalid entitlement source or status.');
            }
            if ($grant->ends_at !== null && $grant->ends_at->lt($grant->starts_at)) {
                throw new InvalidArgumentException('Entitlement end cannot precede its start.');
            }
        });
        self::updating(function (self $grant): void {
            if (array_diff(array_keys($grant->getDirty()), ['status', 'ends_at', 'ended_reason', 'updated_at']) !== []) {
                throw new LogicException('Entitlement origin is immutable.');
            }
        });
        self::deleting(fn () => throw new LogicException('End or revoke entitlements instead of deleting them.'));
    }
}
