<?php

namespace Tests\Feature\Admin;

use App\Models\MemberGroup;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberGroupPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_explains_saved_rules_defaults_and_request_overrides(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['max_streams' => 2, 'request_limit' => 0, 'seerr_access' => false, 'request_overrides' => ['request_limit'], 'access_expires_at' => now()->addDays(3)]);
        $first = MemberGroup::create(['name' => 'Basic', 'color' => 'gray', 'max_streams' => 2, 'request_limit' => 0, 'seerr_access' => false]);
        $second = MemberGroup::create(['name' => 'Plus', 'color' => 'gray', 'no_end' => true, 'max_streams' => 4, 'request_limit' => 10, 'seerr_access' => true]);
        $member->groups()->attach([$first->id, $second->id]);
        Http::fake();

        $this->actingAs($admin)->studio('/admin/users/'.$member->id.'/account', 'AdminMember')
            ->assertJsonPath('props.groupPolicy.streams.value', 2)
            ->assertJsonPath('props.groupPolicy.streams.default', 4)
            ->assertJsonPath('props.groupPolicy.streams.mismatch', true)
            ->assertJsonPath('props.groupPolicy.quota.value', 0)
            ->assertJsonPath('props.groupPolicy.quota.default', 10)
            ->assertJsonPath('props.groupPolicy.quota.source', 'override')
            ->assertJsonPath('props.groupPolicy.quota.mismatch', false)
            ->assertJsonPath('props.groupPolicy.requests.default', true)
            ->assertJsonPath('props.groupPolicy.requests.mismatch', true)
            ->assertJsonPath('props.groupPolicy.noEnd.default', true)
            ->assertJsonPath('props.groupPolicy.noEnd.mismatch', true);
        $this->assertSame(0, $member->fresh()->request_limit);
        Http::assertNothingSent();
    }

    public function test_profile_distinguishes_unset_group_rules_from_zero_and_unlimited(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['max_streams' => null, 'request_limit' => null, 'seerr_access' => true, 'access_expires_at' => null]);
        Http::fake();

        $this->actingAs($admin)->studio('/admin/users/'.$member->id.'/account', 'AdminMember')
            ->assertJsonPath('props.groupPolicy.quota.value', null)
            ->assertJsonPath('props.groupPolicy.quota.source', 'member')
            ->assertJsonPath('props.groupPolicy.streams.default', null)
            ->assertJsonPath('props.groupPolicy.requests.default', null)
            ->assertJsonPath('props.groupPolicy.noEnd.default', null)
            ->assertJsonPath('props.groupPolicy.noEnd.mismatch', false);
        Http::assertNothingSent();
    }
}
