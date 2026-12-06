<?php

namespace App\Models;

use App\Support\Permission;
use Illuminate\Database\Eloquent\Model;

/**
 * A staff role made by a full admin (Roles): a name and a list of
 * permissions. Admins with this role have its key in users.admin_role.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property list<string> $permissions
 */
class StaffRole extends Model
{
    protected $fillable = ['name', 'description', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (StaffRole $role) {
            $role->key ??= 'role-'.strtolower(bin2hex(random_bytes(5)));
        });
        static::saving(function (StaffRole $role) {
            $role->permissions = array_values(array_intersect(Permission::all(), (array) $role->permissions));
        });
    }

    public function holders(): int
    {
        return User::query()->where('is_admin', true)->where('admin_role', $this->key)->count();
    }
}
