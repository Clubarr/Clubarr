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

class ServerUsersTest extends TestCase
{
    use RefreshDatabase;

    private function server(string $name): MediaServer
    {
        return MediaServer::create(['name' => $name, 'type' => ServerType::Silo, 'url' => 'https://private.example.test', 'api_key' => 'secret-server-key', 'is_enabled' => true]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::fake();
    }

    public function test_linked_users_are_server_scoped_and_filtered_without_remote_calls(): void
    {
        $server = $this->server('Cinema');
        $other = $this->server('Other');
        $member = User::factory()->create(['name' => 'Cinema member']);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Pending, 'remote_username' => 'Pending cinema', 'claim_url' => 'https://secret-claim.test', 'claim_id' => 'private-claim-id']);
        User::factory()->create()->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active, 'remote_username' => 'Active cinema']);
        User::factory()->create()->serverAccounts()->create(['media_server_id' => $other->id, 'status' => AccountStatus::Pending, 'remote_username' => 'Other private user']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->studio('/admin/media-servers/'.$server->id.'/users?status=pending&search=Cinema', 'ServerUsers')
            ->assertJsonPath('props.counts.pending', 1)
            ->assertJsonPath('props.counts.active', 1)
            ->assertJsonPath('props.records.total', 1)
            ->assertJsonPath('props.records.data.0.id', $account->id)
            ->assertJsonPath('props.records.data.0.member', 'Cinema member')
            ->assertJsonPath('props.records.data.0.memberUrl', route('filament.admin.studio.members.detail', $member).'#server-account-'.$account->id)
            ->assertDontSee('Other private user')->assertDontSee('secret-claim.test')->assertDontSee('private-claim-id')
            ->assertDontSee('private.example.test')->assertDontSee('secret-server-key');
        Http::assertNothingSent();
    }

    public function test_staff_without_member_view_permission_only_get_counts_and_staff_cannot_browse_admin_accounts(): void
    {
        $server = $this->server('Cinema');
        $member = User::factory()->create(['name' => 'Private member']);
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active, 'remote_username' => 'Private username']);
        $admin = User::factory()->create(['name' => 'Private admin', 'is_admin' => true]);
        $admin->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active]);
        $role = StaffRole::create(['name' => 'Server only', 'permissions' => [Permission::SERVERS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        $url = '/admin/media-servers/'.$server->id.'/users';
        $this->actingAs($staff)->studio($url, 'ServerUsers')
            ->assertJsonPath('props.records', null)
            ->assertJsonPath('props.counts.active', 2)
            ->assertDontSee('Private member')->assertDontSee('Private username')->assertDontSee('Private admin');
        $role->update(['permissions' => [Permission::SERVERS, Permission::MEMBERS_VIEW]]);
        $this->flushSession();
        $this->studio($url, 'ServerUsers')->assertJsonPath('props.records.total', 1)->assertJsonPath('props.records.data.0.member', 'Private member')
            ->assertDontSee('Private admin');
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']))->flushSession();
        $this->get($url)->assertForbidden();
    }
}
