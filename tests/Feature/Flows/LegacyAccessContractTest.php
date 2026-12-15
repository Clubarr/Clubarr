<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\AccessEnded;
use App\Notifications\AccessEndingSoon;
use App\Services\GroupRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LegacyAccessContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
    }

    private function account(User $member, string $host, AccountStatus $status = AccountStatus::Active): ServerAccount
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => $host, 'url' => 'http://'.$host, 'api_key' => 'k']);

        return ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id, 'remote_id' => 'member', 'remote_username' => 'member', 'status' => $status]);
    }

    public function test_legacy_access_requires_an_active_account_and_no_global_suspension(): void
    {
        $member = User::factory()->create(['access_expires_at' => null]);
        $this->assertFalse($member->hasActiveAccess());
        $account = $this->account($member, 'pending.local', AccountStatus::Pending);
        $this->assertFalse($member->hasActiveAccess());
        $account->update(['status' => AccountStatus::Disabled]);
        $this->assertFalse($member->hasActiveAccess());
        $account->update(['status' => AccountStatus::Active]);
        $this->assertTrue($member->hasActiveAccess());
        $member->forceFill(['disabled_at' => now()])->save();
        $this->assertFalse($member->hasActiveAccess());
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_legacy_model_uses_a_strictly_past_expiry_boundary(): void
    {
        $member = User::factory()->create(['access_expires_at' => now()->addSecond()]);
        $this->account($member, 'boundary.local');
        $this->assertFalse($member->hasAccessExpired());
        $this->assertTrue($member->hasActiveAccess());

        $this->travel(1)->seconds();
        $this->assertFalse($member->hasAccessExpired());
        $this->assertTrue($member->hasActiveAccess());

        $this->travel(1)->seconds();
        $this->assertTrue($member->hasAccessExpired());
        $this->assertFalse($member->hasActiveAccess());
        Http::assertNothingSent();
    }

    public function test_legacy_job_closes_all_active_servers_at_the_global_deadline_only_once(): void
    {
        $member = User::factory()->create(['access_expires_at' => now()->addSecond()]);
        $first = $this->account($member, 'first.local');
        $second = $this->account($member, 'second.local');
        $unlimited = User::factory()->create(['access_expires_at' => null]);
        $unlimitedAccount = $this->account($unlimited, 'unlimited.local');
        Http::fake([
            'first.local/Users/member' => Http::response(['Id' => 'member', 'Policy' => []]),
            'first.local/Users/member/Policy' => Http::response(null, 204),
            'second.local/Users/member' => Http::response(['Id' => 'member', 'Policy' => []]),
            'second.local/Users/member/Policy' => Http::response(null, 204),
        ]);

        $this->artisan('clubarr:check-access')->assertSuccessful();
        $this->assertSame(AccountStatus::Active, $first->fresh()->status);
        $this->assertSame(AccountStatus::Active, $second->fresh()->status);
        Notification::assertSentToTimes($member, AccessEndingSoon::class, 1);
        Http::assertNothingSent();

        $this->travel(1)->seconds();
        $this->assertFalse($member->fresh()->hasAccessExpired());
        $this->artisan('clubarr:check-access')->assertSuccessful();
        $this->assertSame(AccountStatus::Disabled, $first->fresh()->status);
        $this->assertSame(AccountStatus::Disabled, $second->fresh()->status);
        $this->assertSame(AccountStatus::Active, $unlimitedAccount->fresh()->status);
        $this->assertFalse($member->fresh()->hasActiveAccess());
        Notification::assertSentToTimes($member, AccessEnded::class, 1);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://first.local/Users/member/Policy' && $request['IsDisabled'] === true);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://second.local/Users/member/Policy' && $request['IsDisabled'] === true);

        $requestCount = Http::recorded()->count();
        $this->travel(1)->seconds();
        $this->artisan('clubarr:check-access')->assertSuccessful();
        $this->assertSame($requestCount, Http::recorded()->count());
        Notification::assertSentToTimes($member, AccessEnded::class, 1);
        Notification::assertSentToTimes($member, AccessEndingSoon::class, 1);
        Notification::assertNotSentTo($unlimited, AccessEnded::class);
    }

    public function test_legacy_no_end_group_clears_global_expiry_without_clearing_suspension(): void
    {
        $member = User::factory()->create(['access_expires_at' => now()->addDay(), 'disabled_at' => now()]);
        $group = MemberGroup::create(['name' => 'No expiry', 'color' => 'gray', 'no_end' => true]);
        $member->groups()->attach($group);

        $this->assertFalse(app(GroupRules::class)->applyLocal($member));
        $this->assertNull($member->fresh()->access_expires_at);
        $this->assertNotNull($member->fresh()->disabled_at);
        Http::assertNothingSent();
    }

    public function test_legacy_library_scope_distinguishes_unknown_from_known_all_and_explicit_empty(): void
    {
        $unknown = new ServerAccount(['library_ids' => null, 'library_access_known' => false]);
        $all = new ServerAccount(['library_ids' => null, 'library_access_known' => true]);
        $invited = new ServerAccount(['library_ids' => null, 'library_access_known' => false, 'invitation_id' => 1]);
        $empty = new ServerAccount(['library_ids' => [], 'library_access_known' => false]);
        $selected = new ServerAccount(['library_ids' => ['movies'], 'library_access_known' => false]);

        $this->assertFalse($unknown->knowsLibraryAccess());
        $this->assertTrue($all->knowsLibraryAccess());
        $this->assertNull($all->library_ids);
        $this->assertTrue($invited->knowsLibraryAccess());
        $this->assertTrue($empty->knowsLibraryAccess());
        $this->assertSame([], $empty->library_ids);
        $this->assertTrue($selected->knowsLibraryAccess());
        $this->assertSame(['movies'], $selected->library_ids);
    }
}
