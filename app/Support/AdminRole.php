<?php

namespace App\Support;

use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Staff roles. An admin without a role (admin_role null) is a full admin:
 * everything, including other admins and roles. Every other admin has a
 * role: a built-in one (moderator, as before Phase 3, plus support,
 * operator and auditor) or one made under Roles (a StaffRole, its key in
 * admin_role). A role is a list of Permission values; an unknown role
 * (removed) allows nothing but the dashboard.
 *
 * Moderators keep exactly what they had: members, invitations, requests,
 * applications, problems, messages and statistics, but not settings,
 * servers, groups, API keys or the log, and never other admins.
 */
final class AdminRole
{
    public const MODERATOR = 'moderator';

    public const SUPPORT = 'support';

    public const OPERATOR = 'operator';

    public const AUDITOR = 'auditor';

    /** @return array<string, list<string>> the built-in roles' permissions */
    public static function builtIn(): array
    {
        return [
            self::MODERATOR => [Permission::MEMBERS_VIEW, Permission::MEMBERS_MANAGE, Permission::INVITATIONS, Permission::ADMISSIONS,
                Permission::SUPPORT, Permission::COMMUNITY, Permission::STATISTICS],
            self::SUPPORT => [Permission::MEMBERS_VIEW, Permission::INVITATIONS, Permission::ADMISSIONS, Permission::SUPPORT],
            self::OPERATOR => [Permission::SERVERS, Permission::INTEGRATIONS, Permission::SYSTEM, Permission::JOBS, Permission::BACKUPS_VIEW,
                Permission::BACKUPS_MANAGE, Permission::AUDIT, Permission::STATISTICS, Permission::STATISTICS_LIVE, Permission::REQUESTS, Permission::AUTOMATION],
            self::AUDITOR => [Permission::MEMBERS_VIEW, Permission::SYSTEM, Permission::BACKUPS_VIEW, Permission::AUDIT, Permission::AUDIT_EXPORT,
                Permission::STATISTICS],
        ];
    }

    /** @return array<string, string> every role that can be given, by key: full admin first, then built-in, then own roles */
    public static function options(): array
    {
        return ['admin' => __('Admin (everything)'), ...self::builtInLabels(),
            ...StaffRole::query()->orderBy('name')->pluck('name', 'key')->map(fn ($name) => (string) $name)->all()];
    }

    /** @return array<string, string> */
    public static function builtInLabels(): array
    {
        return [
            self::MODERATOR => __('Moderator (members and requests)'),
            self::SUPPORT => __('Support (members, invitations and support)'),
            self::OPERATOR => __('Operator (servers, jobs, backups and health)'),
            self::AUDITOR => __('Auditor (read-only: log, health and backups)'),
        ];
    }

    public static function full(?User $user = null): bool
    {
        $user ??= self::current();

        return $user !== null && $user->is_admin && $user->disabled_at === null && $user->admin_role === null;
    }

    public static function can(?User $user, string $permission): bool
    {
        $user ??= self::current();
        if ($user === null || ! $user->is_admin || $user->disabled_at !== null) {
            return false;
        }

        return $user->admin_role === null || in_array($permission, self::permissionsOf($user->admin_role), true);
    }

    /** @return list<string> */
    public static function permissions(User $user): array
    {
        if (! $user->is_admin) {
            return [];
        }

        return $user->admin_role === null ? Permission::all() : self::permissionsOf($user->admin_role);
    }

    /** @return list<string> a role's permissions; none for an unknown role */
    public static function permissionsOf(string $role): array
    {
        if (isset(self::builtIn()[$role])) {
            return self::builtIn()[$role];
        }
        $cache = app()->bound('request') ? request()->attributes : null;
        $key = 'clubarr.role.'.$role;
        if ($cache?->has($key)) {
            return $cache->get($key);
        }
        $stored = StaffRole::query()->where('key', $role)->value('permissions');
        $list = array_values(array_intersect(Permission::all(), is_array($stored) ? $stored : (json_decode((string) $stored, true) ?: [])));
        $cache?->set($key, $list);

        return $list;
    }

    public static function label(User $user): ?string
    {
        if (! $user->is_admin) {
            return null;
        }
        if ($user->admin_role === null) {
            return __('Admin');
        }

        return self::builtInLabels()[$user->admin_role] ?? StaffRole::query()->where('key', $user->admin_role)->value('name') ?? __('Unknown role');
    }

    /**
     * May $actor give $role ('admin' or null: full admin) to someone? Only a
     * full admin makes full admins; anyone else with "admins.manage" gives
     * only roles that allow nothing they can't do themselves.
     */
    public static function mayGive(User $actor, ?string $role): bool
    {
        if (self::full($actor)) {
            return $role === null || $role === 'admin' || array_key_exists($role, self::options());
        }
        if (! self::can($actor, Permission::ADMINS) || $role === null || $role === 'admin' || ! array_key_exists($role, self::options())) {
            return false;
        }

        return array_diff(self::permissionsOf($role), self::permissions($actor)) === [];
    }

    /**
     * May $actor see ($change false) or change someone's account? Members
     * (not admins) need members.view or members.manage. Another admin needs
     * a full admin, or admins.manage and a target that is not a full admin
     * and can do nothing the actor can't. Nobody changes their own role here.
     */
    public static function mayHandle(?User $actor, User $target, bool $change = true): bool
    {
        if ($actor === null || ! $actor->is_admin) {
            return false;
        }
        if (! $target->is_admin) {
            return self::can($actor, $change ? Permission::MEMBERS_MANAGE : Permission::MEMBERS_VIEW);
        }
        if (self::full($actor)) {
            return true;
        }

        return self::can($actor, Permission::ADMINS) && ! self::full($target) && ! $target->is($actor)
            && array_diff(self::permissions($target), self::permissions($actor)) === [];
    }

    private static function current(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
