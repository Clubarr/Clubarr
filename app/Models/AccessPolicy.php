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

    public function exempts(User $user): bool
    {
        return in_array($user->id, array_map('intval', (array) $this->exempt_user_ids), true);
    }
}
