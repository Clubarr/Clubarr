<?php

namespace Tests\Feature\MediaServers;

use App\Enums\ServerType;
use App\MediaServers\Data\SessionData;
use App\MediaServers\Drivers\SiloDriver;
use App\MediaServers\MediaServerException;
use App\MediaServers\SessionsUnavailable;
use App\Models\MediaServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiloSessionsTest extends TestCase
{
    use RefreshDatabase;

    private function driver(): SiloDriver
    {
        return new SiloDriver(MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'https://silo.local', 'api_key' => 'silo-key']));
    }

    public function test_native_pages_preserve_identity_units_and_unknown_telemetry(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => true]),
            'silo.local/api/v2/admin/sessions?*' => Http::sequence()->push([
                'items' => [['session_id' => 'session-a', 'user_id' => '9007199254740993', 'username' => 'anna', 'media_type' => 'episode', 'media_title' => 'Pilot', 'series_title' => 'Severance', 'season_number' => 1, 'episode_number' => 2, 'media_item_id' => 'ep42', 'position_seconds' => 125.5, 'file_duration' => 3600, 'is_paused' => true, 'effective_play_method' => 'transcode', 'target_resolution' => '1080p', 'target_video_codec' => 'h264', 'target_audio_codec' => 'aac', 'stream_bitrate_kbps' => 8000, 'transcode_hw_accel' => 'vaapi', 'client_name' => 'Silo TV', 'device_platform' => 'android', 'device_id' => 'device-1', 'stream_location' => 'remote']],
                'page' => ['has_more' => true, 'next_cursor' => 'opaque-next'],
            ])->push([
                'items' => [['session_id' => 'session-b', 'user_id' => '2', 'username' => 'bo', 'media_title' => 'Arrival', 'is_paused' => false, 'effective_play_method' => 'remux', 'position_seconds' => 0]],
                'page' => ['has_more' => false],
            ]),
        ]);

        [$first, $second] = $this->driver()->sessions();
        $this->assertSame(SiloDriver::sessionKey('session-a'), $first->key);
        $this->assertSame(['9007199254740993', 'Severance', 'S01E02 · Pilot', 'episode', 'ep42', 125500, 3600000, 'paused', SessionData::TRANSCODE, 1080, 8000, 'h264', 'aac', true, 'Silo TV', 'android', 'device-1', false],
            [$first->userId, $first->title, $first->episode, $first->type, $first->posterRef, $first->positionMs, $first->durationMs, $first->state, $first->decision, $first->height, $first->bitrateKbps, $first->videoCodec, $first->audioCodec, $first->hardware, $first->client, $first->platform, $first->deviceId, $first->local]);
        $this->assertSame([SessionData::DIRECT_STREAM, 0, null, null, null, null], [$second->decision, $second->positionMs, $second->durationMs, $second->bandwidthKbps, $second->hardware, $second->controlId]);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), 'cursor=opaque-next') && $request->header('Authorization')[0] === 'Bearer silo-key');
    }

    public function test_unsupported_is_not_an_empty_observation(): void
    {
        Http::fake(['silo.local/api/v2/admin/sessions/capabilities' => Http::response([], 404)]);
        $this->expectException(SessionsUnavailable::class);
        $this->driver()->sessions();
    }

    public function test_broken_pagination_does_not_publish_partial_results(): void
    {
        Http::fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => true]),
            'silo.local/api/v2/admin/sessions?*' => Http::response(['items' => [['session_id' => 's1', 'is_paused' => false]], 'page' => ['has_more' => true, 'next_cursor' => '']]),
        ]);
        $this->expectException(MediaServerException::class);
        $this->driver()->sessions();
    }
}
