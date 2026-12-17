<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\AccessEnded;
use App\Notifications\AccessEndingSoon;
use App\Services\GroupRules;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MemberLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiry_warns_pending_members_but_leaves_paused_and_pending_accounts_untouched(): void
    {
        $this->travelTo(now()->startOfSecond());
        Http::preventStrayRequests();
        Notification::fake();
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Legacy', 'url' => 'http://legacy.local', 'api_key' => 'k']);
        $pending = User::factory()->create(['access_expires_at' => now()->addSecond()]);
        $paused = User::factory()->create(['access_expires_at' => now()->addSecond(), 'disabled_at' => now(), 'inactive_paused_at' => now()]);
        $protected = User::factory()->create(['access_expires_at' => now()->addSecond()]);
        $protected->groups()->attach(MemberGroup::create(['name' => 'Unlimited', 'color' => 'gray', 'no_end' => true]));
        app(GroupRules::class)->applyLocal($protected);

        $accounts = [];
        foreach ([[$pending, AccountStatus::Pending], [$paused, AccountStatus::Disabled], [$protected, AccountStatus::Active]] as [$member, $status]) {
            $accounts[] = ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id,
                'remote_id' => 'legacy'.$member->id, 'remote_username' => 'legacy'.$member->id, 'status' => $status,
                'library_ids' => null, 'library_access_known' => false]);
        }

        foreach ([0, 1, 2] as $seconds) {
            if ($seconds > 0) {
                $this->travel(1)->seconds();
            }
            $this->artisan('clubarr:check-access')->assertSuccessful();
            $this->assertFalse($pending->fresh()->hasActiveAccess());
            $this->assertFalse($paused->fresh()->hasActiveAccess());
            $this->assertNotNull($paused->fresh()->inactive_paused_at);
            $this->assertTrue($protected->fresh()->hasActiveAccess());
            foreach ($accounts as $account) {
                $this->assertSame($account->status, $account->fresh()->status);
                $this->assertFalse($account->fresh()->knowsLibraryAccess());
            }
            Http::assertNothingSent();
            Notification::assertSentToTimes($pending, AccessEndingSoon::class, 1);
            Notification::assertNotSentTo($pending, AccessEnded::class);
            foreach ([$paused, $protected] as $member) {
                Notification::assertNotSentTo($member, AccessEndingSoon::class);
                Notification::assertNotSentTo($member, AccessEnded::class);
            }
        }
    }

    public function test_lifecycle_distinguishes_suspension_expiry_and_inactivity_protection(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['access_expires_at' => now()->subDay()]);
        $member->forceFill(['disabled_at' => now()->subHours(2), 'inactive_paused_at' => now()->subHours(2),
            'inactivity_grace_until' => now()->addDays(2), 'expiry_warned_at' => now()->subDays(3)])->save();
        $group = MemberGroup::create(['name' => 'Protected', 'color' => 'gray']);
        $group->forceFill(['inactivity_exempt' => true])->save();
        $member->groups()->attach($group);
        Http::fake();

        $this->actingAs($admin)->studio('/admin/users/'.$member->id.'/account', 'AdminMember')
            ->assertJsonPath('props.lifecycle.suspended', true)
            ->assertJsonPath('props.lifecycle.expired', true)
            ->assertJsonPath('props.lifecycle.inactivityPaused', true)
            ->assertJsonPath('props.lifecycle.inactivityProtected', true)
            ->assertJsonPath('props.lifecycle.exemptGroups.0', 'Protected')
            ->assertJsonPath('props.lifecycle.renewalAllowed', true);
        $this->assertNotNull($member->fresh()->disabled_at);
        Http::assertNothingSent();
    }

    public function test_renewal_presets_do_not_convert_open_ended_or_group_protected_access_to_a_deadline(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['access_expires_at' => null]);
        Http::fake();
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->studio($url, 'AdminMember')
            ->assertJsonPath('props.lifecycle.renewalAllowed', false)
            ->assertJsonPath('props.lifecycle.renewalPresets', []);
        $member->forceFill(['access_expires_at' => now()->addDays(3)])->save();
        $group = MemberGroup::create(['name' => 'No expiry', 'color' => 'gray', 'no_end' => true]);
        $member->groups()->attach($group);
        $this->studio($url, 'AdminMember')
            ->assertJsonPath('props.lifecycle.groupNoEnd', true)
            ->assertJsonPath('props.lifecycle.renewalAllowed', false)
            ->assertJsonPath('props.lifecycle.renewalPresets', []);
        Http::assertNothingSent();
    }

    public function test_renewal_presets_use_the_future_end_date_or_today_for_expired_members(): void
    {
        $this->travelTo(now()->startOfMinute());
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['access_expires_at' => now()->addDays(10)]);
        Http::fake();
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->studio($url, 'AdminMember')
            ->assertJsonPath('props.lifecycle.renewalPresets.1.ends', now()->addDays(40)->format('Y-m-d\TH:i'));
        $member->forceFill(['access_expires_at' => now()->subDay()])->save();
        $this->studio($url, 'AdminMember')
            ->assertJsonPath('props.lifecycle.renewalPresets.1.ends', now()->addDays(30)->format('Y-m-d\TH:i'));
        Http::assertNothingSent();
    }
}
