<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Roles: the built-in ones (read only) and the club's own. Only full admins
 * make, change or remove roles, so nobody can give themselves more than
 * they have; staff with "admins.manage" see them to give them.
 */
final class AdminRolesController
{
    public function index(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $counts = User::query()->where('is_admin', true)->selectRaw("COALESCE(admin_role, 'admin') as role, COUNT(*) as total")
            ->groupBy('role')->pluck('total', 'role');
        $layout = StudioLayout::for($admin, 'roles');
        $layout['urls'] += ['roles' => route('filament.admin.studio.roles'), 'saveRole' => route('filament.admin.studio.roles.save'),
            'staff' => route('filament.admin.studio.members', ['role' => 'admins'])];

        $groups = Permission::groups();
        if (! app(CommerceMode::class)->setupVisible()) {
            unset($groups[__('Commerce')]);
        }
        $visible = array_merge(...array_map('array_keys', array_values($groups)));

        return Inertia::render('AdminRoles', $layout + [
            'canEdit' => AdminRole::full($admin),
            'permissions' => collect($groups)->map(fn (array $items, string $group) => [
                'group' => $group, 'items' => collect($items)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            ])->values(),
            'roles' => [
                ['key' => 'admin', 'name' => __('Admin'), 'description' => __('Everything, including other admins and roles.'), 'builtIn' => true,
                    'permissions' => $visible, 'holders' => (int) ($counts['admin'] ?? 0)],
                ...collect(AdminRole::builtInLabels())->map(fn (string $label, string $key) => ['key' => $key, 'name' => $label, 'description' => null,
                    'builtIn' => true, 'permissions' => AdminRole::builtIn()[$key], 'holders' => (int) ($counts[$key] ?? 0)])->values(),
                ...StaffRole::query()->orderBy('name')->get()->map(fn (StaffRole $role) => ['id' => $role->id, 'key' => $role->key, 'name' => $role->name,
                    'description' => $role->description, 'builtIn' => false, 'permissions' => array_values(array_intersect($role->permissions, $visible)), 'holders' => (int) ($counts[$role->key] ?? 0),
                    'updateUrl' => route('filament.admin.studio.roles.save', $role), 'removeUrl' => route('filament.admin.studio.roles.remove', $role)]),
            ],
        ]);
    }

    public function save(Request $request, ?StaffRole $role = null): RedirectResponse
    {
        abort_unless(AdminRole::full($request->user()), 403);
        $allowed = Permission::all();
        if (! app(CommerceMode::class)->setupVisible()) {
            $allowed = array_values(array_filter($allowed, fn (string $key) => ! str_starts_with($key, 'commerce.')));
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('staff_roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in($allowed)],
        ]);
        $role ??= new StaffRole;
        $before = $role->exists ? $role->permissions : [];
        // Editing unrelated permissions must not revoke hidden grants on an existing role.
        $retained = array_diff($before, $allowed);
        $role->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'permissions' => array_values(array_unique(array_merge($data['permissions'], $retained)))]);
        $role->save();
        Audit::log($role->wasRecentlyCreated ? 'role.created' : 'role.updated', $role, [
            'name' => $role->name, 'added' => array_values(array_diff($role->permissions, $before)), 'removed' => array_values(array_diff($before, $role->permissions)),
        ]);
        Inertia::flash('notice', __('Role saved.'));

        return to_route('filament.admin.studio.roles');
    }

    public function remove(Request $request, StaffRole $role): RedirectResponse
    {
        abort_unless(AdminRole::full($request->user()), 403);
        if ($role->holders() > 0) {
            throw ValidationException::withMessages(['role' => __('Give its :count staff member(s) another role first.', ['count' => $role->holders()])]);
        }
        $role->delete();
        Audit::log('role.removed', null, ['name' => $role->name]);
        Inertia::flash('notice', __('Role removed.'));

        return to_route('filament.admin.studio.roles');
    }
}
