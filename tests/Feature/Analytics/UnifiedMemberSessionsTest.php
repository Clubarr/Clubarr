<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityCollector;
use App\Analytics\MemberLiveSessions;
use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UnifiedMemberSessionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['is_admin' => true]);
    }

    private function account(User $member, MediaServer $server, string $id): void
    {
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => $id, 'remote_username' => 'same-name', 'status' => AccountStatus::Active]);
    }

    public function test_native_member_snapshot_is_scoped_by_exact_account_and_not_cached_member_id(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $server = MediaServer::create(['name' => 'Silo', 'type' => 'silo', 'url' => 'http://silo.local', 'api_key' => 'private-key']);
        $this->account($member, $server, '5');
        $this->account($other, $server, '6');
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => true]),
            'silo.local/api/v2/admin/sessions?*' => Http::response(['items' => [
                ['session_id' => 'own', 'user_id' => '5', 'username' => 'same-name', 'media_title' => 'Own film', 'is_paused' => false],
                ['session_id' => 'other', 'user_id' => '6', 'username' => 'same-name', 'media_title' => 'Private other film', 'is_paused' => false],
            ], 'page' => ['has_more' => false]]),
        ]);
        app(ActivityCollector::class)->collect(now());
        $this->actingAs($member)->getJson('/my-devices/live')->assertOk()->assertJsonCount(1, 'streams')
            ->assertJsonPath('streams.0.title', 'Own film')->assertJsonPath('streams.0.canStop', false)
            ->assertDontSee('Private other film')->assertDontSee('private-key')->assertJsonMissingPath('streams.0.userId');
        $this->travel(15)->minutes();
        $this->getJson('/my-devices/live')->assertOk()->assertJsonPath('streams', null);
    }

    public function test_tracearr_fallback_cannot_be_attributed_by_a_matching_display_name(): void
    {
        $member = User::factory()->create();
        $server = MediaServer::create(['name' => 'Silo', 'type' => 'silo', 'url' => 'http://silo.local', 'api_key' => 'k', 'monitoring_source' => 'tracearr']);
        $this->account($member, $server, '5');
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [
            $server->id => ['state' => 'ok', 'streams' => 1, 'source' => 'tracearr'],
        ], 'sessions' => [['serverId' => $server->id, 'key' => 'fake', 'userId' => '5', 'memberId' => $member->id, 'username' => 'same-name', 'title' => 'Unverified']]], 600);
        Http::fake();
        $this->actingAs($member)->getJson('/my-devices/live')->assertOk()->assertJsonPath('streams', null)->assertDontSee('Unverified');
        $this->assertFalse(app(MemberLiveSessions::class)->stop($member, 'native:'.$server->id.':fake'));
        Http::assertNothingSent();
    }

    public function test_removed_account_cannot_read_or_stop_a_cached_native_session(): void
    {
        $member = User::factory()->create();
        $server = MediaServer::create(['name' => 'Home', 'type' => 'jellyfin', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->account($member, $server, 'a');
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [
            $server->id => ['state' => 'ok', 'streams' => 1, 'source' => 'native'],
        ], 'sessions' => [['serverId' => $server->id, 'key' => 'cached', 'userId' => 'a', 'memberId' => $member->id, 'title' => 'Private film', 'controlId' => 'handle']]], 600);
        $member->serverAccounts()->delete();
        Http::fake();
        $this->assertNull(app(MemberLiveSessions::class)->snapshot($member)['streams']);
        $this->assertFalse(app(MemberLiveSessions::class)->stop($member, 'native:'.$server->id.':cached'));
        Http::assertNothingSent();
    }
}
