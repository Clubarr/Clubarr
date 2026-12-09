<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityAggregator;
use App\Analytics\ActivityCollector;
use App\Analytics\ActivityImport;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Data\SessionData;
use App\MediaServers\Drivers\SiloDriver;
use App\Models\ActivityDaily;
use App\Models\ActivitySample;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\User;
use App\Services\Retention;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Collecting, normalising, deduplicating, summing, importing and forgetting plays; servers faked over HTTP. */
class CollectionTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // Whole seconds: PostgreSQL's timestamp(0) rounds fractions, which would move watched time by a second.
        $this->travelTo(now()->startOfSecond());
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
    }

    private function server(ServerType $type, string $host): MediaServer
    {
        return MediaServer::create(['type' => $type, 'name' => $type->label(), 'url' => 'http://'.$host, 'api_key' => 'k', 'settings' => $type === ServerType::Plex ? ['machine_id' => 'm1'] : null]);
    }

    /** @return array<string, mixed> a Jellyfin /Sessions entry */
    private function jellyfinSession(bool $paused = false): array
    {
        return ['Id' => 's1', 'UserId' => 'jf-anna', 'UserName' => 'anna', 'Client' => 'Jellyfin Web', 'DeviceName' => 'Firefox',
            'NowPlayingItem' => ['Id' => 'ep9', 'Name' => 'Pilot', 'SeriesName' => 'Severance', 'SeriesId' => 'sev', 'Type' => 'Episode', 'ParentIndexNumber' => 1, 'IndexNumber' => 1,
                'RunTimeTicks' => 33_000_000_000, 'MediaStreams' => [['Type' => 'Video', 'Codec' => 'hevc', 'Height' => 2160], ['Type' => 'Audio', 'Codec' => 'eac3']]],
            'PlayState' => ['PositionTicks' => 6_000_000_000, 'IsPaused' => $paused, 'PlayMethod' => 'Transcode'],
            'TranscodingInfo' => ['VideoCodec' => 'h264', 'AudioCodec' => 'aac', 'Bitrate' => 8_000_000, 'Height' => 1080, 'TranscodeReasons' => ['VideoCodecNotSupported'], 'HardwareAccelerationType' => 'vaapi']];
    }

    public function test_jellyfin_sessions_are_normalised_kept_once_and_counted_while_playing(): void
    {
        $jf = $this->server(ServerType::Jellyfin, 'jf.local');
        $this->anna->serverAccounts()->create(['media_server_id' => $jf->id, 'remote_id' => 'jf-anna', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        Http::fake(['jf.local/Sessions*' => Http::sequence()->push([$this->jellyfinSession(), ['Id' => 'idle', 'UserId' => 'x']])->push([$this->jellyfinSession()])->push([$this->jellyfinSession(true)])->push([])->push([])]);
        $collector = app(ActivityCollector::class);

        $live = $collector->collect(now());
        $s = $live['sessions'][0];
        $this->assertCount(1, $live['sessions'], 'a session without anything playing is not a stream');
        $this->assertSame(['Severance', 'S01E01 · Pilot', 'episode', SessionData::TRANSCODE, 'VideoCodecNotSupported', true, 1080, 8000, 'h264', 600000, 3300000, $this->anna->id],
            [$s['title'], $s['episode'], $s['type'], $s['decision'], $s['transcodeReason'], $s['hardware'], $s['height'], $s['bitrateKbps'], $s['videoCodec'], $s['positionMs'], $s['durationMs'], $s['memberId']]);
        $this->assertSame('ok', $live['servers'][$jf->id]['state']);

        $this->travel(60)->seconds();
        $collector->collect(now());
        $this->travel(60)->seconds();
        $collector->collect(now());
        $row = PlaySession::sole();
        $this->assertSame([60000, $this->anna->id, 'live', null], [$row->watched_ms, $row->user_id, $row->source, $row->ended_at], 'one row; the paused minute is not watched time');

        $this->travel(60)->seconds();
        $collector->collect(now());
        $this->assertNull($row->fresh()->ended_at, 'one empty answer does not end a play');
        $this->travel(90)->seconds();
        $collector->collect(now());
        $this->assertNotNull($row->fresh()->ended_at, 'missing for two intervals: ended');
        $this->assertSame([1, 1, 5, 0], [ActivitySample::first()->streams, ActivitySample::first()->transcodes, ActivitySample::count(), ActivitySample::query()->latest('id')->value('streams')]);
    }

    public function test_plex_sessions_say_direct_stream_bandwidth_library_and_the_member(): void
    {
        $plex = $this->server(ServerType::Plex, 'plex.local');
        $this->anna->serverAccounts()->create(['media_server_id' => $plex->id, 'remote_id' => '42', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        Http::fake(['plex.local/status/sessions' => Http::response(['MediaContainer' => ['Metadata' => [[
            'sessionKey' => '7', 'ratingKey' => '99', 'type' => 'movie', 'title' => 'Arrival', 'thumb' => '/library/metadata/99/thumb/1700000000', 'viewOffset' => 1200000, 'duration' => 6960000,
            'librarySectionTitle' => 'Films', 'User' => ['id' => '42', 'title' => 'anna'], 'Player' => ['product' => 'Plex for Apple TV', 'title' => 'Living room', 'platform' => 'tvOS', 'state' => 'playing'],
            'Session' => ['bandwidth' => 12000], 'Media' => [['videoCodec' => 'h264', 'audioCodec' => 'ac3', 'height' => 1080, 'bitrate' => 10500]],
            'TranscodeSession' => ['videoDecision' => 'copy', 'audioDecision' => 'copy'],
        ]]]])]);

        $s = app(ActivityCollector::class)->collect(now())['sessions'][0];

        $this->assertSame(['Arrival', SessionData::DIRECT_STREAM, 12000, 'Films', 'Plex for Apple TV', 'Living room', '/library/metadata/99/thumb/1700000000', false, $this->anna->id],
            [$s['title'], $s['decision'], $s['bandwidthKbps'], $s['library'], $s['client'], $s['device'], $s['posterRef'], $s['hardware'], $s['memberId']]);
    }

    public function test_older_silo_is_unsupported_and_a_failing_server_is_left_alone_for_a_while(): void
    {
        $silo = $this->server(ServerType::Silo, 'silo.local');
        $jf = $this->server(ServerType::Jellyfin, 'jf.local');
        Http::fake(['silo.local/api/v2/admin/sessions/capabilities' => Http::response([], 404), 'jf.local/Sessions*' => Http::sequence()->push([$this->jellyfinSession()])->whenEmpty(Http::response('down', 503))]);
        $collector = app(ActivityCollector::class);
        $collector->collect(now());

        $this->travel(60)->seconds();
        $failed = $collector->collect(now());
        $this->assertSame(['unsupported', 'failed'], [$failed['servers'][$silo->id]['state'], $failed['servers'][$jf->id]['state']]);

        $this->travel(30)->seconds();
        $waiting = $collector->collect(now());
        $calls = count(Http::recorded());
        $this->travel(10)->seconds();
        $collector->collect(now());
        $this->assertSame($calls, count(Http::recorded()), 'not asked again inside its wait');
        $this->assertTrue($waiting['sessions'][0]['stale'], 'the last picture is kept, marked stale');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'silo.local/api/v2/admin/sessions?'));
    }

    public function test_the_command_collects_only_once_per_interval(): void
    {
        $this->server(ServerType::Jellyfin, 'jf.local');
        Http::fake(['jf.local/Sessions*' => Http::response([])]);
        app(SiteSettings::class)->set(['analytics_interval' => '120']);

        Artisan::call('clubarr:collect-activity');
        $this->travel(60)->seconds();
        Artisan::call('clubarr:collect-activity');
        $this->travel(61)->seconds();
        Artisan::call('clubarr:collect-activity');

        Http::assertSentCount(2);
    }

    public function test_days_are_summed_and_imports_add_nothing_twice(): void
    {
        $plex = $this->server(ServerType::Plex, 'plex.local');
        $this->anna->serverAccounts()->create(['media_server_id' => $plex->id, 'remote_id' => '42', 'remote_username' => 'Anna', 'status' => AccountStatus::Active]);
        app(SiteSettings::class)->set(['tautulli_url' => 'http://tautulli.local', 'tautulli_api_key' => 'tk']);
        $started = now()->subDay()->setTime(20, 0)->getTimestamp();
        Http::fake(['tautulli.local/api/v2*' => Http::response(['response' => ['result' => 'success', 'data' => ['data' => [
            ['user' => 'anna', 'media_type' => 'movie', 'title' => 'Arrival', 'started' => $started, 'play_duration' => 3600, 'platform' => 'tvOS', 'player' => 'Living room'],
            ['user' => 'stranger', 'media_type' => 'episode', 'grandparent_title' => 'Dark', 'title' => 'Secrets', 'started' => $started + 60, 'play_duration' => 1800],
        ]]]])]);

        // A play Clubarr already saw live (same user, within ten minutes) is not imported again.
        PlaySession::create(['media_server_id' => $plex->id, 'remote_user' => 'anna', 'user_id' => $this->anna->id, 'source' => 'live', 'session_key' => 'plex:1:1', 'title' => 'Arrival',
            'started_at' => now()->setTimestamp($started + 120), 'last_seen_at' => now()->setTimestamp($started + 3600), 'watched_ms' => 3_480_000]);
        $this->assertSame(1, app(ActivityImport::class)->fromWatchSource(7));
        PlaySession::where('source', 'live')->delete();
        $this->assertSame(1, app(ActivityImport::class)->fromWatchSource(7));
        $this->assertSame(0, app(ActivityImport::class)->fromWatchSource(7), 'again: nothing twice');
        $this->assertSame(2, PlaySession::count());
        $this->assertSame($this->anna->id, PlaySession::query()->where('title', 'Arrival')->value('user_id'), 'matched by user name, any case');
        $this->assertSame('Dark', PlaySession::query()->where('remote_user', 'stranger')->value('show'));

        app(ActivityAggregator::class)->day(now()->subDay());
        $day = ActivityDaily::sole();
        $this->assertSame([2, 5_400_000, 2], [$day->plays, $day->watched_ms, $day->users]);
    }

    public function test_silo_live_and_history_share_session_identity_without_double_counting(): void
    {
        $silo = $this->server(ServerType::Silo, 'silo.local');
        $this->anna->serverAccounts()->create(['media_server_id' => $silo->id, 'remote_id' => '5', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        Http::fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => true]),
            'silo.local/api/v2/admin/sessions?*' => Http::response(['items' => [['session_id' => 'native-1', 'user_id' => '5', 'username' => 'anna', 'media_type' => 'movie', 'media_title' => 'Arrival', 'position_seconds' => 60, 'file_duration' => 6000, 'is_paused' => false, 'effective_play_method' => 'direct']], 'page' => ['has_more' => false]]),
            'silo.local/api/v2/admin/playback-history*' => Http::response(['items' => [
                ['session_id' => 'native-1', 'user_id' => '5', 'started_at' => now()->subMinutes(10)->toIso8601String(), 'ended_at' => now()->toIso8601String(), 'watched_seconds' => 600, 'media_type' => 'movie', 'media_title' => 'Arrival'],
                ['session_id' => 'unseen-2', 'user_id' => '5', 'started_at' => now()->subHours(3)->toIso8601String(), 'ended_at' => now()->subHours(2)->toIso8601String(), 'watched_seconds' => 3600, 'media_type' => 'movie', 'media_title' => 'Heat'],
            ], 'page' => ['has_more' => false]]),
        ]);
        $live = app(ActivityCollector::class)->collect(now());
        $this->assertSame('ok', $live['servers'][$silo->id]['state']);
        $this->assertSame(1, $live['servers'][$silo->id]['streams']);
        $this->assertSame($this->anna->id, $live['sessions'][0]['memberId']);
        $this->assertSame(SiloDriver::sessionKey('native-1'), $live['sessions'][0]['key']);
        $this->assertSame(1, app(ActivityImport::class)->fromServerHistory());
        $this->assertSame(0, app(ActivityImport::class)->fromServerHistory());
        $this->assertSame(2, PlaySession::count());
    }

    public function test_silo_history_is_read_per_member_with_real_durations(): void
    {
        $silo = $this->server(ServerType::Silo, 'silo.local');
        $this->anna->serverAccounts()->create(['media_server_id' => $silo->id, 'remote_id' => 'u5', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        Http::fake(['silo.local/api/v2/admin/playback-history*' => Http::response(['items' => [
            ['user_id' => 'u5', 'started_at' => now()->subHours(3)->toIso8601String(), 'ended_at' => now()->subHours(2)->toIso8601String(), 'duration_seconds' => 7000,
                'watched_seconds' => 3000, 'media_type' => 'movie', 'media_title' => 'Perfect Days', 'client_name' => 'Silo TV', 'media_item_id' => 'm1'],
        ], 'page' => ['has_more' => false]])]);

        $this->assertSame(1, app(ActivityImport::class)->fromServerHistory());
        $this->assertSame(0, app(ActivityImport::class)->fromServerHistory());
        $play = PlaySession::sole();
        $this->assertSame(['Perfect Days', 3_000_000, 'history', $this->anna->id, 'Silo TV'], [$play->title, $play->watched_ms, $play->source, $play->user_id, $play->platform]);
    }

    public function test_old_data_is_forgotten_and_a_members_plays_go_with_them(): void
    {
        $jf = $this->server(ServerType::Jellyfin, 'jf.local');
        $make = fn ($at, $user = null) => PlaySession::create(['media_server_id' => $jf->id, 'user_id' => $user, 'source' => 'live', 'session_key' => uniqid(), 'title' => 'X',
            'started_at' => $at, 'last_seen_at' => $at]);
        $make(now()->subDays(400));
        $make(now()->subDays(10), $this->anna->id);
        ActivitySample::create(['media_server_id' => $jf->id, 'sampled_at' => now()->subDays(40), 'streams' => 1, 'transcodes' => 0, 'direct_streams' => 0, 'direct_plays' => 1, 'bandwidth_kbps' => 1]);

        app(Retention::class)->run();
        $this->assertSame(1, PlaySession::count());
        $this->assertSame(0, ActivitySample::count());

        $this->anna->serverAccounts()->create(['media_server_id' => $jf->id, 'remote_id' => 'jf-anna', 'remote_username' => 'Anna', 'status' => AccountStatus::Active]);
        PlaySession::create(['media_server_id' => $jf->id, 'remote_user' => 'anna', 'source' => 'tautulli', 'session_key' => 'imp', 'title' => 'By name only', 'started_at' => now(), 'last_seen_at' => now()]);
        $this->anna->delete();
        $this->assertSame(0, PlaySession::count(), 'rows tied to her user name go too');
    }
}
