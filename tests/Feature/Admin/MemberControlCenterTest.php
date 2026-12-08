<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberControlCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_totals_and_lifecycle_filters_use_saved_access_and_exclude_administrators(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->create(['name' => 'Expiring member', 'access_expires_at' => now()->addDays(3)]);
        User::factory()->create(['name' => 'Expired member', 'access_expires_at' => now()->subDay()]);
        User::factory()->create(['name' => 'Paused member', 'disabled_at' => now(), 'access_expires_at' => now()->subDay()]);
        $active = User::factory()->create(['name' => 'Active member', 'access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Cinema', 'type' => ServerType::Silo, 'url' => 'https://silo.test', 'api_key' => 'secret', 'is_enabled' => true]);
        $active->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '123', 'remote_username' => 'member', 'status' => AccountStatus::Active]);
        Http::fake();
        $this->actingAs($admin)->studio('/admin/users?role=members&lifecycle=expiring', 'Directory')
            ->assertJsonPath('props.memberOverview.total', 4)
            ->assertJsonPath('props.memberOverview.enabled', 2)
            ->assertJsonPath('props.memberOverview.expiring', 1)
            ->assertJsonPath('props.memberOverview.expired', 1)
            ->assertJsonPath('props.memberOverview.disabled', 1)
            ->assertJsonPath('props.memberOverview.withoutActiveServer', 1)
            ->assertJsonPath('props.records.total', 1)
            ->assertJsonPath('props.records.data.0.name', 'Expiring member');
        $this->studio('/admin/users?role=members&lifecycle=without-active-server', 'Directory')
            ->assertJsonPath('props.records.total', 1)
            ->assertJsonPath('props.records.data.0.name', 'Expiring member');
        $this->studio('/admin/users?role=members&lifecycle=expired', 'Directory')
            ->assertJsonPath('props.records.total', 1)
            ->assertJsonPath('props.records.data.0.name', 'Expired member');
        Http::assertNothingSent();
    }

    public function test_view_only_staff_cannot_see_bulk_actions_or_administrator_counts(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $role = StaffRole::create(['name' => 'Read only', 'permissions' => [Permission::MEMBERS_VIEW]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        Http::fake();
        $this->actingAs($staff)->studio('/admin/users?role=admins', 'Directory')
            ->assertJsonPath('props.memberOverview.total', 1)
            ->assertJsonPath('props.records.total', 1)
            ->assertJsonPath('props.records.data.0.id', $member->id)
            ->assertJsonPath('props.bulkUrl', null)
            ->assertJsonPath('props.createUrl', null)
            ->assertJsonPath('props.exportUrl', null);
        Http::assertNothingSent();
    }
}
