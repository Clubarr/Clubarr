<?php

namespace Tests\Feature\Admin;

use App\Models\MemberGroup;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\GroupRules;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'request_provider' => 'arr']);
        Http::fake();
    }

    public function test_request_policy_explains_saved_values_group_defaults_and_overrides_without_writes(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['seerr_access' => false, 'request_limit' => 0, 'request_overrides' => ['request_limit']]);
        $low = MemberGroup::create(['name' => 'Basic', 'request_limit' => 2, 'seerr_access' => false]);
        $high = MemberGroup::create(['name' => 'Premium', 'request_limit' => 8, 'seerr_access' => true]);
        $member->groups()->attach([$low->id, $high->id]);
        app(GroupRules::class)->applyLocal($member);
        $entry = $member->mediaRequests()->create(['title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42, 'cost' => 1]);
        $this->actingAs($admin)->studio('/admin/request-queue', 'AdminRequestQueue')
            ->assertJsonPath('props.center.policy.provider', 'arr')
            ->assertJsonPath('props.center.policy.windowDays', 7)
            ->assertJsonPath('props.center.policy.configured', false);
        $this->studio('/admin/request-queue/'.$entry->id, 'AdminRequestDetail')
            ->assertJsonPath('props.detail.policy.access.value', true)
            ->assertJsonPath('props.detail.policy.access.source', 'group')
            ->assertJsonPath('props.detail.policy.access.groupDefault', true)
            ->assertJsonPath('props.detail.policy.quota.value', 0)
            ->assertJsonPath('props.detail.policy.quota.source', 'override')
            ->assertJsonPath('props.detail.policy.quota.groupDefault', 8)
            ->assertJsonPath('props.detail.policy.remaining', 0)
            ->assertJsonPath('props.detail.policy.memberUrl', route('filament.admin.studio.members.detail', $member).'#request-access');
        $this->assertDatabaseHas('users', ['id' => $member->id, 'request_limit' => 0, 'seerr_access' => true]);
        Http::assertNothingSent();
    }

    public function test_policy_is_hidden_without_member_permission_and_unlimited_is_not_zero(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['seerr_access' => true, 'request_limit' => null]);
        $entry = $member->mediaRequests()->create(['title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'cost' => 1]);
        $url = '/admin/request-queue/'.$entry->id;
        $role = StaffRole::create(['name' => 'Queue only', 'permissions' => [Permission::REQUESTS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        $this->actingAs($staff)->studio($url, 'AdminRequestDetail')->assertJsonPath('props.detail.policy', null);
        $this->actingAs($admin)->studio($url, 'AdminRequestDetail')
            ->assertJsonPath('props.detail.policy.quota.value', null)
            ->assertJsonPath('props.detail.policy.quota.source', 'member')
            ->assertJsonPath('props.detail.policy.remaining', null);
        Http::assertNothingSent();
    }
}
