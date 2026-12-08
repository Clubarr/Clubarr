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

class MemberProfileOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_distinguishes_saved_account_states_and_membership_eligibility(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['access_expires_at' => now()->addDays(3), 'seerr_access' => true, 'request_limit' => 0]);

        foreach ([
            [ServerType::Jellyfin, AccountStatus::Active, true],
            [ServerType::Plex, AccountStatus::Pending, true],
            [ServerType::Emby, AccountStatus::Disabled, true],
            [ServerType::Silo, AccountStatus::Active, false],
        ] as [$type, $status, $enabled]) {
            $server = MediaServer::create(['name' => $type->label(), 'type' => $type, 'url' => 'https://'.$type->value.'.test', 'api_key' => 'private-server-token', 'is_enabled' => $enabled]);
            $member->serverAccounts()->create(['media_server_id' => $server->id, 'status' => $status, 'remote_id' => '42', 'remote_username' => 'member']);
        }
        Http::fake();
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->studio($url, 'AdminMember')
            ->assertJsonPath('props.profileOverview.state', 'enabled')
            ->assertJsonPath('props.profileOverview.expiring', true)
            ->assertJsonPath('props.profileOverview.accounts.total', 4)
            ->assertJsonPath('props.profileOverview.accounts.active', 1)
            ->assertJsonPath('props.profileOverview.accounts.pending', 1)
            ->assertJsonPath('props.profileOverview.accounts.disabled', 1)
            ->assertJsonPath('props.profileOverview.accounts.serverDisabled', 1)
            ->assertJsonPath('props.profileOverview.eligibleAccounts', 1)
            ->assertJsonPath('props.requestAccess.remaining', 0)
            ->assertDontSee('private-server-token');
        $member->forceFill(['disabled_at' => now()])->save();
        $this->assertNotNull($member->fresh()->disabled_at);
        $this->studio($url, 'AdminMember')
            ->assertJsonPath('props.profileOverview.state', 'disabled')
            ->assertJsonPath('props.profileOverview.accounts.active', 1)
            ->assertJsonPath('props.profileOverview.eligibleAccounts', 0)
            ->assertJsonPath('props.profileOverview.expiring', false);
        Http::assertNothingSent();
    }

    public function test_read_only_staff_can_view_profile_but_not_change_access(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['access_expires_at' => now()->subDay()]);
        $role = StaffRole::create(['name' => 'Member viewer', 'permissions' => [Permission::MEMBERS_VIEW]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        Http::fake();
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($staff)->studio($url, 'AdminMember')
            ->assertJsonPath('props.profileOverview.state', 'expired')
            ->assertJsonPath('props.profileOverview.accounts.total', 0)
            ->assertJsonPath('props.canEdit', false);
        $this->post($url.'/access', ['enabled' => false])->assertForbidden();
        Http::assertNothingSent();
    }
}
