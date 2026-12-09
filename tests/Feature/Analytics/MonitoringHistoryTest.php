<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityCollector;
use App\Analytics\ActivityImport;
use App\Enums\AccountStatus;
use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitoringHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER = '7ba31a8d-c4d0-41ce-b5ef-fb902926325c';

    private function silo(): MediaServer
    {
        return MediaServer::create(['name' => 'Silo', 'type' => 'silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
    }

    private function configureTracearr(): void
    {
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tr.local', 'tracearr_api_key' => 'trr_pub_key']);
    }

    public function test_silo_finalized_session_key_is_stable_when_start_time_changes(): void
    {
        $this->travelTo(now()->startOfSecond());
        $server = $this->silo();
        $member = User::factory()->create();
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '5', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        $row = ['session_id' => 'final-1', 'user_id' => '5', 'started_at' => now()->subHour()->toIso8601String(), 'ended_at' => now()->subMinutes(5)->toIso8601String(), 'measured' => true, 'played_seconds' => 1200, 'media_type' => 'movie', 'media_title' => 'Film'];
        Http::preventStrayRequests()->fake(['silo.local/api/v2/admin/playback-history*' => function () use (&$row) {
            return Http::response(['items' => [$row], 'page' => ['has_more' => false]]);
        }]);
        $this->assertSame(1, app(ActivityImport::class)->fromServerHistory());
        $row['started_at'] = now()->subMinutes(59)->toIso8601String();
        $this->assertSame(0, app(ActivityImport::class)->fromServerHistory());
        $this->assertSame(1, PlaySession::count());
    }

    public function test_silo_repeated_history_cursor_fails_without_importing_partial_history(): void
    {
        $server = $this->silo();
        $member = User::factory()->create();
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '5', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        $row = ['session_id' => 'partial', 'user_id' => '5', 'started_at' => now()->subHour()->toIso8601String(), 'media_title' => 'Film'];
        Http::preventStrayRequests()->fake(['silo.local/api/v2/admin/playback-history*' => Http::response([
            'items' => [$row], 'page' => ['has_more' => true, 'next_cursor' => 'repeat'],
        ])]);
        $this->assertSame(0, app(ActivityImport::class)->fromServerHistory());
        $this->assertSame(0, PlaySession::count());
        Http::assertSentCount(2);
    }

    public function test_hourly_import_only_reads_explicit_tracearr_history_and_skips_disabled_mapping(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->configureTracearr();
        $server = $this->silo();
        $server->update(['monitoring_source' => 'tracearr', 'tracearr_server_id' => self::SERVER, 'monitoring_since' => now()->subHours(2)]);
        $row = ['id' => 'chain', 'server_id' => self::SERVER, 'server_type' => 'silo', 'media_title' => 'Film', 'started_at' => now()->subHour()->toIso8601String(), 'stopped_at' => now()->subMinutes(5)->toIso8601String()];
        Http::preventStrayRequests()->fake(['tr.local/api/v2/public/history*' => Http::response(['data' => [$row], 'meta' => ['nextCursor' => null]])]);
        $this->assertSame(1, app(ActivityImport::class)->fromWatchSource(2, true));
        $this->assertSame(0, app(ActivityImport::class)->fromWatchSource(2, true));
        $server->update(['is_enabled' => false]);
        $this->assertSame(0, app(ActivityImport::class)->fromWatchSource(2, true));
    }

    public function test_disabled_tracearr_mapping_does_not_fall_through_to_an_unmapped_server(): void
    {
        $this->configureTracearr();
        MediaServer::create(['name' => 'Offline Plex', 'type' => 'plex', 'url' => 'http://old.local', 'api_key' => 'k', 'is_enabled' => false, 'tracearr_server_id' => self::SERVER]);
        MediaServer::create(['name' => 'Other Plex', 'type' => 'plex', 'url' => 'http://new.local', 'api_key' => 'k']);
        Http::preventStrayRequests()->fake(['tr.local/api/v2/public/history*' => Http::response(['data' => [[
            'id' => 'chain', 'server_id' => self::SERVER, 'server_type' => 'plex', 'media_title' => 'Private film', 'started_at' => now()->subHour()->toIso8601String(),
        ]], 'meta' => ['nextCursor' => null]])]);
        $this->assertSame(0, app(ActivityImport::class)->fromWatchSource(7));
        $this->assertSame(0, PlaySession::count());
    }

    public function test_authoritative_source_change_is_a_single_server_event(): void
    {
        $this->configureTracearr();
        $server = $this->silo();
        $server->update(['tracearr_server_id' => self::SERVER]);
        $available = true;
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/sessions/capabilities' => function () use (&$available) {
                return Http::response(['available' => $available]);
            },
            'silo.local/api/v2/admin/sessions?*' => Http::response(['items' => [], 'page' => ['has_more' => false]]),
            'tr.local/api/v2/public/servers' => Http::response(['data' => [['server_id' => self::SERVER, 'server_type' => 'silo', 'status' => 'up', 'historical' => false]]]),
            'tr.local/api/v2/public/streams' => Http::response(['data' => []]),
        ]);
        app(ActivityCollector::class)->collect(now());
        $available = false;
        $this->travel(60)->seconds();
        app(ActivityCollector::class)->collect(now());
        $this->travel(30)->seconds();
        app(ActivityCollector::class)->collect(now());
        $event = AuditLog::where('action', 'monitoring.source_changed')->sole();
        $this->assertSame($server->id, (int) $event->subject_id);
        $this->assertSame(['from' => 'native', 'to' => 'tracearr', 'fallback' => true], $event->meta);
    }
}
