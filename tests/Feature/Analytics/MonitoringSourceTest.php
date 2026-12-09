<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityCollector;
use App\Analytics\ActivityImport;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitoringSourceTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER = '7ba31a8d-c4d0-41ce-b5ef-fb902926325c';

    private function server(string $mode = 'auto'): MediaServer
    {
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tr.local', 'tracearr_api_key' => 'trr_pub_key']);

        return MediaServer::create(['name' => 'Cinema', 'type' => 'silo', 'url' => 'http://silo.local', 'api_key' => 'k',
            'monitoring_source' => $mode, 'tracearr_server_id' => self::SERVER, 'monitoring_since' => now()->subDay()]);
    }

    private function reported(string $state = 'up'): array
    {
        return ['data' => [['server_id' => self::SERVER, 'server_name' => 'Tracearr Cinema', 'server_type' => 'silo', 'status' => $state, 'historical' => false]]];
    }

    private function streams(): array
    {
        return ['data' => [
            ['id' => 'tr-session', 'server_id' => self::SERVER, 'server_type' => 'silo', 'username' => 'A display alias',
                'media_title' => 'Arrival', 'media_type' => 'movie', 'state' => 'playing', 'duration_ms' => 60000,
                'progress_ms' => 12000, 'is_transcode' => false, 'video_decision' => 'directplay', 'bitrate' => 5000],
            ['id' => 'other', 'server_id' => 'fba31a8d-c4d0-41ce-b5ef-fb902926325c', 'server_type' => 'silo', 'media_title' => 'Other server'],
        ]];
    }

    public function test_all_four_mapped_provider_types_share_one_read_only_tracearr_snapshot(): void
    {
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tr.local', 'tracearr_api_key' => 'trr_pub_key']);
        $servers = [];
        $inventory = [];
        $streams = [];
        foreach (['plex', 'jellyfin', 'emby', 'silo'] as $i => $type) {
            $id = sprintf('7ba31a8d-c4d0-41ce-b5ef-fb90292632%02d', $i);
            $servers[] = MediaServer::create(['name' => $type, 'type' => $type, 'url' => 'http://'.$type.'.local', 'api_key' => 'k',
                'monitoring_source' => 'tracearr', 'tracearr_server_id' => $id, 'monitoring_since' => now()->subDay()]);
            $inventory[] = ['server_id' => $id, 'server_name' => $type, 'server_type' => $type, 'status' => 'up', 'historical' => false];
            $streams[] = ['id' => 'stream-'.$i, 'server_id' => $id, 'server_type' => $type, 'username' => 'same-name',
                'media_title' => 'Film '.$i, 'media_type' => 'movie', 'state' => 'playing'];
        }
        Http::preventStrayRequests()->fake([
            'tr.local/api/v2/public/servers' => Http::response(['data' => $inventory]),
            'tr.local/api/v2/public/streams' => Http::response(['data' => $streams]),
        ]);
        $live = app(ActivityCollector::class)->collect(now());
        foreach ($servers as $server) {
            $this->assertSame('tracearr', $live['servers'][$server->id]['source']);
            $this->assertSame(1, $live['servers'][$server->id]['streams']);
        }
        $this->assertCount(4, $live['sessions']);
        foreach ($live['sessions'] as $row) {
            $this->assertNull($row['memberId']);
            $this->assertNull($row['controlId']);
        }
        $this->assertSame(0, PlaySession::count());
        Http::assertSentCount(2);
    }

    public function test_auto_uses_native_even_if_it_returns_zero(): void
    {
        $server = $this->server();
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => true]),
            'silo.local/api/v2/admin/sessions?*' => Http::response(['items' => [], 'page' => ['has_more' => false]]),
        ]);
        $live = app(ActivityCollector::class)->collect(now());
        $this->assertSame('native', $live['servers'][$server->id]['source']);
        $this->assertSame(0, $live['servers'][$server->id]['streams']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'tr.local'));
    }

    public function test_auto_fallback_shows_one_mapped_tracearr_stream_without_creating_a_second_play(): void
    {
        $server = $this->server();
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => false]),
            'tr.local/api/v2/public/servers' => Http::response($this->reported()),
            'tr.local/api/v2/public/streams' => Http::response($this->streams()),
        ]);
        $live = app(ActivityCollector::class)->collect(now());
        $this->assertSame('tracearr', $live['servers'][$server->id]['source']);
        $this->assertTrue($live['servers'][$server->id]['fallback']);
        $this->assertSame(1, $live['servers'][$server->id]['streams']);
        $this->assertSame('Arrival', $live['sessions'][0]['title']);
        $this->assertNull($live['sessions'][0]['memberId']);
        $this->assertNull($live['sessions'][0]['controlId']);
        $this->assertSame(0, PlaySession::count());
    }

    public function test_tracearr_only_does_not_contact_native_and_down_is_not_zero(): void
    {
        $server = $this->server('tracearr');
        Http::preventStrayRequests()->fake([
            'tr.local/api/v2/public/servers' => Http::response($this->reported('down')),
            'tr.local/api/v2/public/streams' => Http::response(['data' => []]),
        ]);
        $live = app(ActivityCollector::class)->collect(now());
        $this->assertSame('failed', $live['servers'][$server->id]['state']);
        $this->assertArrayNotHasKey('streams', $live['servers'][$server->id]);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'silo.local'));
    }

    public function test_tracearr_mode_imports_only_finalized_mapped_history_after_source_selection(): void
    {
        $server = $this->server('tracearr');
        $this->travelTo(now()->startOfSecond());
        $server->update(['monitoring_since' => now()->subHours(2)]);
        $row = ['id' => 'play-one', 'server_id' => self::SERVER, 'server_type' => 'silo', 'server_name' => 'Renamed in Tracearr',
            'media_type' => 'movie', 'media_title' => 'Arrival', 'started_at' => now()->subHour()->toIso8601String(),
            'stopped_at' => now()->subMinutes(5)->toIso8601String(), 'duration_ms' => 1800000, 'user' => ['username' => 'A display alias']];
        Http::preventStrayRequests()->fake(['tr.local/api/v2/public/history*' => Http::response(['data' => [
            $row,
            array_replace($row, ['id' => 'old', 'started_at' => now()->subDays(2)->toIso8601String()]),
            array_replace($row, ['id' => 'ongoing', 'stopped_at' => null]),
            array_replace($row, ['id' => 'wrong-server', 'server_id' => 'fba31a8d-c4d0-41ce-b5ef-fb902926325c']),
        ], 'meta' => ['nextCursor' => null]])]);
        $this->assertSame(0, app(ActivityImport::class)->fromServerHistory());
        $this->assertSame(1, app(ActivityImport::class)->fromWatchSource(7));
        $this->assertSame(0, app(ActivityImport::class)->fromWatchSource(7));
        $play = PlaySession::sole();
        $this->assertSame($server->id, $play->media_server_id);
        $this->assertSame('tracearr', $play->source);
        $this->assertNull($play->user_id);
    }

    public function test_server_settings_save_valid_source_and_reject_duplicate_mappings(): void
    {
        $server = $this->server();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Http::preventStrayRequests()->fake(['tr.local/api/v2/public/servers' => Http::response($this->reported())]);
        $url = '/admin/media-servers/'.$server->id.'/connection';
        $data = ['name' => $server->name, 'url' => $server->url, 'is_enabled' => true, 'monitoring_source' => 'tracearr', 'tracearr_server_id' => self::SERVER];
        $this->post($url, $data)->assertRedirect('/admin/media-servers');
        $this->assertSame('tracearr', $server->fresh()->monitoring_source);
        $this->assertNotNull($server->fresh()->monitoring_since);
        $this->studio($url, 'MediaServerSettings')->assertJsonPath('props.server.monitoring_source', 'tracearr');
        $other = MediaServer::create(['name' => 'Other', 'type' => 'silo', 'url' => 'http://other.local', 'api_key' => 'k']);
        $this->post('/admin/media-servers/'.$other->id.'/connection', array_replace($data, ['name' => $other->name, 'url' => $other->url]))->assertSessionHasErrors('tracearr_server_id');
    }
}
