<?php

namespace Tests\Feature\Admin;

use App\Analytics\ActivityCollector;
use App\Models\MediaServer;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardLiveActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_offers_live_endpoint_only_to_staff_with_live_permission(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        Http::fake();
        $this->actingAs($admin)->studio('/admin', 'AdminHome')
            ->assertJsonPath('props.liveDataUrl', url('/admin/analytics/live/summary'))
            ->assertJsonMissingPath('props.watching');
        $role = StaffRole::create(['name' => 'Statistics only', 'permissions' => [Permission::STATISTICS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        $this->actingAs($staff)->studio('/admin', 'AdminHome')
            ->assertJsonPath('props.liveDataUrl', null)
            ->assertJsonMissingPath('props.watching');
        $this->getJson('/admin/analytics/live/data')->assertForbidden();
        $this->getJson('/admin/analytics/live/summary')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_summary_limits_details_without_losing_totals_and_excludes_stale_sessions(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $server = MediaServer::create(['name' => 'Plex', 'type' => 'plex', 'url' => 'http://plex.test', 'api_key' => 'secret', 'is_enabled' => true]);
        $silo = MediaServer::create(['name' => 'Silo', 'type' => 'silo', 'url' => 'http://silo.test', 'api_key' => 'secret', 'is_enabled' => true]);
        $sessions = [];
        for ($i = 0; $i < 10; $i++) {
            $sessions[] = ['serverId' => $server->id, 'key' => 'session-'.$i, 'memberId' => null, 'username' => 'viewer',
                'title' => 'Film '.$i, 'decision' => $i === 9 ? 'transcode' : 'direct_play', 'bitrateKbps' => 1000, 'ip' => 'private-ip'];
        }
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [
            $server->id => ['state' => 'ok', 'streams' => 10],
        ], 'sessions' => $sessions]);
        $this->actingAs($admin)->getJson('/admin/analytics/live/summary')->assertOk()
            ->assertJsonCount(8, 'preview')->assertJsonPath('totals.streams', 10)
            ->assertJsonPath('totals.transcode', 1)->assertJsonPath('totals.directPlay', 9)
            ->assertJsonPath('totals.bandwidthKbps', 10000)->assertJsonPath('totals.estimated', 10)
            ->assertJsonPath('remaining', 2)->assertDontSee('private-ip')->assertDontSee('secret')
            ->assertJsonPath('totals.measured', 1)->assertJsonPath('totals.servers', 2);
        $this->travel(15)->minutes();
        $this->getJson('/admin/analytics/live/summary')->assertOk()->assertJsonCount(0, 'preview')
            ->assertJsonPath('totals.streams', null)->assertJsonPath('historical', 10);
        Http::assertNothingSent();
    }
}
