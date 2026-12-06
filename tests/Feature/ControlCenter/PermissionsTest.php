<?php

namespace Tests\Feature\ControlCenter;

use App\Http\Middleware\AuthorizeAdminRoute;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Roles and permissions: one map for every admin route, built-in roles as before, the club's own roles, and no way up. */
class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
    }

    /** A new session for each person (the session remembers whose password it was opened with). */
    private function signIn(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function staff(?string $role, string $email = 'staff@example.com'): User
    {
        $user = new User(['name' => 'Staff '.($role ?? 'admin'), 'email' => $email, 'password' => 'Staff-pass-1234']);
        $user->is_admin = true;
        $user->admin_role = $role;
        $user->save();

        return $user;
    }

    public function test_every_admin_route_is_checked_and_has_a_permission(): void
    {
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (! in_array(AuthorizeAdminRoute::class, $middleware, true) || AuthorizeAdminRoute::redirects($route)) {
                continue;
            }
            if (AuthorizeAdminRoute::permissionFor((string) $route->getName()) === null) {
                $missing[] = $route->uri().' ('.$route->getName().')';
            }
        }
        $this->assertSame([], $missing, 'Admin routes without a permission (full admins only until mapped).');

        // Every admin page behind /admin (except sign-in, set-up and password reset) goes through the check.
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin') && ! str_contains((string) $route->getName(), '.auth.') && ! AuthorizeAdminRoute::redirects($route)
                && ! in_array($route->uri(), ['admin/login', 'admin/login/verify', 'admin/login/cancel'], true)) {
                $this->assertContains(AuthorizeAdminRoute::class, $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_every_permission_in_the_map_and_roles_exists(): void
    {
        $all = Permission::all();
        foreach (AuthorizeAdminRoute::MAP as $permission) {
            $this->assertTrue(in_array($permission, [AuthorizeAdminRoute::ANY, AuthorizeAdminRoute::FULL], true) || in_array($permission, $all, true), $permission);
        }
        foreach (AdminRole::builtIn() as $permissions) {
            $this->assertSame([], array_diff($permissions, $all));
        }
    }

    public function test_full_admins_and_moderators_keep_what_they_had(): void
    {
        $this->signIn($this->staff(null));
        foreach (['/admin', '/admin/settings', '/admin/audit-logs', '/admin/system', '/admin/jobs', '/admin/backups', '/admin/roles', '/admin/media-servers'] as $path) {
            $r = $this->get($path);
            $this->assertSame(200, $r->status(), $path.' -> '.$r->headers->get('Location'));
        }

        $this->signIn($this->staff(AdminRole::MODERATOR, 'mod@example.com'));
        foreach (['/admin', '/admin/users', '/admin/invitations', '/admin/tickets', '/admin/access-requests', '/admin/club-posts', '/admin/announcements', '/admin/stats'] as $path) {
            $r = $this->get($path);
            $this->assertSame(200, $r->status(), $path.' -> '.$r->headers->get('Location'));
        }
        foreach (['/admin/settings', '/admin/audit-logs', '/admin/system', '/admin/jobs', '/admin/backups', '/admin/roles', '/admin/media-servers',
            '/admin/member-groups', '/admin/api-keys', '/admin/request-queue', '/admin/stats/live', '/admin/users/export', '/admin/system/health'] as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    public function test_an_operator_runs_the_system_but_not_members_or_settings(): void
    {
        $this->signIn($this->staff(AdminRole::OPERATOR));
        foreach (['/admin/system', '/admin/jobs', '/admin/backups', '/admin/media-servers', '/admin/audit-logs', '/admin/system/health'] as $path) {
            $r = $this->get($path);
            $this->assertSame(200, $r->status(), $path.' -> '.$r->headers->get('Location'));
        }
        foreach (['/admin/users', '/admin/settings', '/admin/roles', '/admin/audit-logs/export', '/admin/invitations'] as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    public function test_an_auditor_reads_and_exports_but_changes_nothing(): void
    {
        $this->signIn($this->staff(AdminRole::AUDITOR));
        $this->get('/admin/audit-logs')->assertOk();
        $this->get('/admin/audit-logs/export')->assertOk();
        $this->studio('/admin/backups', 'AdminBackups')->assertJsonPath('props.canManage', false);
        $this->post('/admin/backups', [])->assertForbidden();
        $this->post('/admin/backups/schedule', ['frequency' => 'off', 'time' => '01:00', 'keep' => 3])->assertForbidden();
        $this->post('/admin/jobs/retry', ['uuid' => '00000000-0000-0000-0000-000000000000'])->assertForbidden();
        $this->studio('/admin/jobs', 'AdminJobs')->assertJsonPath('props.canRetry', false);
    }

    public function test_a_custom_role_allows_exactly_its_permissions(): void
    {
        $role = StaffRole::create(['name' => 'Night watch', 'permissions' => [Permission::SYSTEM, Permission::JOBS, 'not.a.permission']]);
        $this->assertSame([Permission::SYSTEM, Permission::JOBS], $role->fresh()->permissions);
        $this->signIn($this->staff($role->key));

        $this->get('/admin/system')->assertOk();
        $this->studio('/admin/jobs', 'AdminJobs')->assertJsonPath('props.canRetry', true);
        $this->get('/admin')->assertOk();
        foreach (['/admin/audit-logs', '/admin/users', '/admin/settings', '/admin/backups'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $navigation = $this->studio('/admin', 'AdminHome')->json('props.urls');
        $this->assertNull($navigation['audit']);
        $this->assertNull($navigation['servers']);

        // A role that is removed (or never existed) allows only the dashboard.
        $this->signIn($this->staff('role-gone', 'gone@example.com'));
        $this->get('/admin')->assertOk();
        $this->get('/admin/system')->assertForbidden();
    }

    public function test_only_full_admins_make_change_and_remove_roles(): void
    {
        $this->signIn($this->staff(AdminRole::OPERATOR, 'op@example.com'));
        $this->post('/admin/roles', ['name' => 'Mine', 'permissions' => Permission::all()])->assertForbidden();

        $this->signIn($this->staff(null));
        $this->post('/admin/roles', ['name' => 'Helpers', 'permissions' => [Permission::SUPPORT, 'admins.everything']])->assertSessionHasErrors('permissions.1');
        $this->post('/admin/roles', ['name' => 'Helpers', 'description' => 'Answer members', 'permissions' => [Permission::SUPPORT, Permission::MEMBERS_VIEW]])
            ->assertRedirect('/admin/roles');
        $role = StaffRole::sole();
        $this->assertTrue(AuditLog::where('action', 'role.created')->exists());

        $helper = $this->staff($role->key, 'helper@example.com');
        $this->delete('/admin/roles/'.$role->id)->assertSessionHasErrors('role');
        $helper->forceFill(['admin_role' => AdminRole::SUPPORT])->save();
        $this->delete('/admin/roles/'.$role->id)->assertRedirect('/admin/roles');
        $this->assertSame(0, StaffRole::count());
        $this->studio('/admin/roles', 'AdminRoles')->assertJsonPath('props.canEdit', true);
    }

    public function test_staff_who_give_roles_never_give_more_than_they_have(): void
    {
        $role = StaffRole::create(['name' => 'Lead', 'permissions' => [Permission::ADMINS, Permission::MEMBERS_VIEW, Permission::MEMBERS_MANAGE,
            Permission::INVITATIONS, Permission::ADMISSIONS, Permission::SUPPORT]]);
        $lead = $this->staff($role->key, 'lead@example.com');
        $full = $this->staff(null, 'full@example.com');
        $member = User::create(['name' => 'Member', 'email' => 'member@example.com', 'password' => 'Member-pass-1234']);
        $operator = $this->staff(AdminRole::OPERATOR, 'operator@example.com');
        $this->signIn($lead);

        $this->assertTrue(AdminRole::mayGive($lead, AdminRole::SUPPORT));
        $this->assertFalse(AdminRole::mayGive($lead, AdminRole::OPERATOR));
        $this->assertFalse(AdminRole::mayGive($lead, 'admin'));

        $url = '/admin/users/'.$member->id.'/account';
        $this->post($url, ['name' => 'Member', 'email' => 'member@example.com', 'is_admin' => true, 'admin_role' => 'admin'])->assertForbidden();
        $this->post($url, ['name' => 'Member', 'email' => 'member@example.com', 'is_admin' => true, 'admin_role' => AdminRole::OPERATOR])->assertForbidden();
        $this->assertFalse($member->fresh()->is_admin);
        $this->post($url, ['name' => 'Member', 'email' => 'member@example.com', 'is_admin' => true, 'admin_role' => AdminRole::SUPPORT])->assertRedirect();
        $this->assertSame([true, AdminRole::SUPPORT], [$member->fresh()->is_admin, $member->fresh()->admin_role]);

        // Never a full admin, someone who can do more, or themselves.
        $this->get('/admin/users/'.$full->id.'/account')->assertForbidden();
        $this->get('/admin/users/'.$operator->id.'/account')->assertForbidden();
        $this->post('/admin/users/'.$lead->id.'/account', ['name' => 'Lead', 'email' => 'lead@example.com', 'is_admin' => true, 'admin_role' => 'admin'])->assertForbidden();
        $this->assertSame($role->key, $lead->fresh()->admin_role);

        // The role list offered is only what they may give.
        $offered = collect($this->studio($url, 'AdminMember')->json('props.roles'))->pluck('value')->all();
        $this->assertContains(AdminRole::SUPPORT, $offered);
        $this->assertNotContains('admin', $offered);
        $this->assertNotContains(AdminRole::OPERATOR, $offered);
    }

    public function test_api_keys_are_for_full_admins_and_stop_working_when_their_admin_gets_a_role(): void
    {
        $admin = $this->staff(null);
        [, $token] = ApiKey::issue('Script', false, $admin);
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer '.$token])->assertOk();
        $admin->forceFill(['admin_role' => AdminRole::OPERATOR])->save();
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->signIn($admin->fresh())->get('/admin/api-keys')->assertForbidden();
    }
}
