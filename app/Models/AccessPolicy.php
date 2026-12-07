<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property bool $enabled
 * @property string $mode monitor | enforce
 * @property bool $dry_run
 * @property string $scope global | server | group | membership | member
 * @property int|null $scope_id
 * @property string|null $scope_value
 * @property int $priority
 * @property array<string, mixed> $rules
 * @property array<string, mixed> $actions
 * @property list<int>|null $exempt_user_ids
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class AccessPolicy extends Model
{
    public const MONITOR = 'monitor';

    public const ENFORCE = 'enforce';

    public const SCOPES = ['global', 'server', 'group', 'membership', 'member'];

    /** How specific each scope is: the more specific wins a rule. */
    public const SPECIFICITY = ['global' => 0, 'server' => 1, 'group' => 2, 'membership' => 3, 'member' => 4];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'dry_run' => 'boolean', 'priority' => 'integer', 'scope_id' => 'integer', 'rules' => 'array', 'actions' => 'array', 'exempt_user_ids' => 'array'];
    }

    /** What a policy does when broken: one more step each time it is broken again in 30 days. */
    public const ACTIONS = ['record', 'warn_member', 'notify_admins', 'stop_stream', 'suspend', 'revoke', 'require_approval'];

    /** Sanctions: only with the global switch and the policy's own allow_sanctions, and after approval unless the admin turned that off. */
    public const SANCTIONS = ['suspend', 'revoke'];

    /** @return array<string, mixed> a new policy's actions: watch, then warn, then tell the admins and stop the stream; no sanctions */
    public static function defaultActions(): array
    {
        return ['ladder' => [['at' => 1, 'do' => ['record']], ['at' => 2, 'do' => ['warn_member']], ['at' => 3, 'do' => ['notify_admins', 'stop_stream']]],
            'grace_minutes' => 2, 'cooldown_minutes' => 60, 'suspend_hours' => 24, 'allow_sanctions' => false, 'approval' => true];
    }

    public function action(string $key, mixed $default = null): mixed
    {
        return ($this->actions ?? [])[$key] ?? self::defaultActions()[$key] ?? $default;
    }

    public function exempts(User $user): bool
    {
        return in_array($user->id, array_map('intval', (array) $this->exempt_user_ids), true);
    }
}
