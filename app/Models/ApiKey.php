<?php

namespace App\Models;

use App\Support\AdminRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A key for the REST API. The key is shown once when made; only its hash
 * and its first characters (to tell keys apart) are stored. A key works only
 * while the admin who made it is an active full admin: one who is disabled,
 * made a moderator or a member, or removed takes their keys with them.
 *
 * @property int $id
 * @property string $name
 * @property string $token_hash
 * @property string $hint
 * @property bool $can_invite
 * @property list<string>|null $scopes null: a key from before scopes (read, and invite when can_invite)
 * @property int|null $rate_limit requests per minute; null: the default
 * @property int|null $created_by
 * @property Carbon|null $last_used_at
 */
class ApiKey extends Model
{
    public const PREFIX = 'clb_';

    protected $fillable = ['name', 'can_invite'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['can_invite' => 'boolean', 'last_used_at' => 'datetime', 'scopes' => 'array', 'rate_limit' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array{0: self, 1: string} the key and its secret (shown once) */
    public static function issue(string $name, bool $canInvite, ?User $by): array
    {
        $token = self::PREFIX.Str::random(40);
        $key = new self(['name' => $name, 'can_invite' => $canInvite]);
        $key->token_hash = hash('sha256', $token);
        $key->hint = substr($token, 0, 8);
        $key->created_by = $by?->id;
        $key->save();

        return [$key, $token];
    }

    /** The request's key, looked up once per request (the rate limiter and the auth middleware both need it). */
    public static function forRequest(Request $request): ?self
    {
        if (! $request->attributes->has('clubarr_api_key_lookup')) {
            $request->attributes->set('clubarr_api_key_lookup', self::findByToken((string) $request->bearerToken()));
        }

        return $request->attributes->get('clubarr_api_key_lookup');
    }

    public static function findByToken(string $token): ?self
    {
        if (! str_starts_with($token, self::PREFIX) || strlen($token) !== strlen(self::PREFIX) + 40) {
            return null;
        }

        $key = self::with('creator')->where('token_hash', hash('sha256', $token))->first();

        return $key !== null && $key->usable() ? $key : null;
    }

    /** Scopes a key can be given; plugins add their own (plugin:<vendor>/<name>:<what>). */
    public const SCOPES = [
        'status:read' => 'Status and health', 'members:read' => 'Members (read)', 'invitations:read' => 'Invitations (read)',
        'invitations:write' => 'Create invitations', 'metrics:read' => 'Metrics for monitoring (Prometheus)', 'webhooks:manage' => 'Webhook endpoints',
    ];

    public function allows(string $scope): bool
    {
        if ($this->scopes === null) {
            // Keys made before scopes keep what they could do.
            return in_array($scope, ['status:read', 'members:read', 'invitations:read'], true) || ($scope === 'invitations:write' && $this->can_invite);
        }

        return in_array($scope, $this->scopes, true) || in_array('*', $this->scopes, true);
    }

    /** Is the admin who made it still an active full admin? */
    public function usable(): bool
    {
        $creator = $this->creator;

        return $creator instanceof User && $creator->disabled_at === null && AdminRole::full($creator);
    }
}
