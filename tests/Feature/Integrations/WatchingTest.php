<?php

namespace Tests\Feature\Integrations;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\SiteSettings;
use App\Services\Watching;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WatchingTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $email, string $username, ?int $maxStreams = null): User
    {
        $server = MediaServer::firstOrCreate(['name' => 'Home'], ['type' => ServerType::Jellyfin, 'url' => 'http://jf.local', 'api_key' => 'k']);
        $user = User::create(['name' => $username, 'email' => $email, 'password' => 'Member-pass-1']);
        $user->forceFill(['max_streams' => $maxStreams])->save();
        ServerAccount::create(['user_id' => $user->id, 'media_server_id' => $server->id, 'remote_id' => $username.'-id', 'remote_username' => $username, 'status' => AccountStatus::Active]);

        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'x']);
        $admin->is_admin = true;
        $admin->save();
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tr.local', 'tracearr_api_key' => 'trr_pub_x']);
    }

    private function streams(array $streams): void
    {
        Http::fake([
            'tr.local/api/v2/public/streams' => Http::response(['data' => $streams]),
            'tr.local/api/v1/public/streams/*' => Http::response(null, 204),
        ]);
    }

    public function test_members_see_and_stop_only_their_own_streams(): void
    {
        $anna = $this->member('anna@example.com', 'anna');
        $this->member('bob@example.com', 'Bob');
        $this->streams([
            ['id' => 's1', 'server_type' => 'jellyfin', 'username' => 'Anna', 'media_title' => 'Dune'],
            ['id' => 's2', 'server_type' => 'jellyfin', 'username' => 'bob', 'media_title' => 'Heat'],
            ['id' => 's3', 'server_type' => 'plex', 'username' => 'anna', 'media_title' => 'Other server type'],
        ]);
        $watching = new Watching;

        $this->assertSame(['s1'], array_column($watching->streamsOf($anna), 'id'));
        $this->assertFalse($watching->stop($anna, 's2'), 'someone else\'s stream');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/s2/terminate'));
        $this->assertTrue($watching->stop($anna, 's1'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/streams/s1/terminate') && $r->header('Authorization')[0] === 'Bearer trr_pub_x');
    }

    public function test_streams_over_the_limit_are_stopped_newest_first(): void
    {
        $this->member('anna@example.com', 'anna', maxStreams: 2);
        $this->member('bob@example.com', 'bob'); // no limit
        $this->streams([
            ['id' => 'a1', 'server_type' => 'jellyfin', 'username' => 'anna', 'started_at' => '2026-11-28T10:00:00Z'],
            ['id' => 'a2', 'server_type' => 'jellyfin', 'username' => 'anna', 'started_at' => '2026-11-28T11:00:00Z'],
            ['id' => 'a3', 'server_type' => 'jellyfin', 'username' => 'anna', 'started_at' => '2026-11-28T12:00:00Z'],
            ['id' => 'b1', 'server_type' => 'jellyfin', 'username' => 'bob'], ['id' => 'b2', 'server_type' => 'jellyfin', 'username' => 'bob'],
            ['id' => 'b3', 'server_type' => 'jellyfin', 'username' => 'bob'],
        ]);

        $this->assertSame(1, (new Watching)->enforceLimits());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/streams/a3/terminate') && str_contains($r['reason'], '2'));
        Http::assertNotSent(fn (Request $r) => preg_match('~/streams/(a1|a2|b\d)/terminate~', $r->url()) === 1);
    }

    public function test_only_listed_posters_are_served_and_only_to_members(): void
    {
        $anna = $this->member('anna@example.com', 'anna');
        $this->get('/posters/'.str_repeat('a', 20))->assertRedirect(); // not signed in
        $this->actingAs($anna)->get('/posters/'.str_repeat('a', 20))->assertNotFound();
        $this->actingAs($anna)->get('/posters/../../etc')->assertNotFound();
        $this->actingAs($anna)->get('/tmdb/..%2F..%2Fetc.jpg')->assertNotFound();
    }

    public function test_live_admin_playback_exposes_tracearr_details_without_private_fields(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $failed = false;
        Http::preventStrayRequests()->fake([
            'tr.local/api/v2/public/streams' => function () use (&$failed) {
                return $failed ? Http::response(null, 503) : Http::response(['data' => [[
                    'id' => 'one', 'server_id' => 's1', 'server_name' => 'Cinema', 'server_type' => 'silo',
                    'media_title' => 'Film', 'state' => 'buffering', 'is_transcode' => true,
                    'username' => 'anna', 'bitrate' => 3600, 'progress_ms' => 2000, 'duration_ms' => 4000,
                    'stream_video_codec' => 'h264', 'ip_address' => '192.0.2.50',
                ]]]);
            },
            'tr.local/api/v2/public/servers' => Http::response(['data' => [[
                'server_id' => 's1', 'server_name' => 'Cinema', 'server_type' => 'silo', 'status' => 'up',
            ], [
                'server_id' => 's2', 'server_name' => 'Offline Plex', 'server_type' => 'plex', 'status' => 'down',
            ]]]),
        ]);
        $live = $this->actingAs(User::where('is_admin', true)->sole())->getJson('/admin/stats/live')->assertOk()
            ->assertJsonPath('streams.0.mode', 'transcode')->assertJsonPath('streams.0.progress', 50)
            ->assertJsonPath('streams.0.bitrate', 3600)->assertJsonPath('servers.0.status', 'up')
            ->assertJsonPath('servers.0.reportsStreams', true)->assertJsonPath('servers.1.reportsStreams', false)->assertDontSee('192.0.2.50');
        $failed = true;
        $this->travel(20)->seconds();
        $this->getJson('/admin/stats/live')->assertOk()->assertJsonPath('state', 'unavailable')
            ->assertJsonPath('updatedAt', $live->json('updatedAt'))->assertJsonPath('streams.0.who', 'anna')
            ->assertJsonPath('servers.1.status', 'down');
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $this->flushSession()->actingAs($moderator)->getJson('/admin/stats/live')->assertForbidden();
    }

    public function test_dashboard_shows_reported_plex_playback_diagnostics_from_tautulli(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'tracearr_url' => '', 'tautulli_url' => 'http://tautulli.local', 'tautulli_api_key' => 'key']);
        Http::preventStrayRequests()->fake(['tautulli.local/api/v2*' => function (Request $request) {
            $data = str_contains($request->url(), 'cmd=get_activity') ? ['sessions' => [
                ['session_id' => '1', 'user' => 'anna', 'title' => 'Film', 'state' => 'buffering', 'transcode_decision' => 'transcode',
                    'stream_bitrate' => '3200', 'stream_video_codec' => 'h264', 'stream_audio_codec' => 'aac', 'transcode_hw_encoding' => '1'],
                ['session_id' => '2', 'user' => 'bo', 'title' => 'Series', 'state' => 'playing', 'transcode_decision' => 'direct play', 'transcode_hw_encoding' => '0'],
            ]] : [];

            return Http::response(['response' => ['result' => 'success', 'data' => $data]]);
        }]);
        $this->actingAs(User::where('is_admin', true)->sole());
        $this->studio('/admin/management', 'AdminManagement', 'activity')
            ->assertJsonPath('props.activity.watching.now.0.playback', [
                'mode' => 'transcode', 'state' => 'buffering', 'bitrate' => 3200,
                'video' => 'H264', 'audio' => 'AAC', 'hwDecode' => null, 'hwEncode' => true,
            ])
            ->assertJsonPath('props.activity.watching.now.1.playback.mode', 'direct-play')
            ->assertJsonPath('props.activity.watching.now.1.playback.hwEncode', null);
    }

    public function test_explicit_monitoring_and_ambiguous_server_types_are_not_subject_to_legacy_name_based_controls(): void
    {
        $anna = $this->member('anna@example.com', 'anna', maxStreams: 1);
        $server = $anna->serverAccounts()->sole()->mediaServer;
        $server->update(['monitoring_source' => 'native']);
        $this->streams([['id' => 's1', 'server_type' => 'jellyfin', 'username' => 'anna'], ['id' => 's2', 'server_type' => 'jellyfin', 'username' => 'anna']]);
        $this->assertSame([], (new Watching)->streamsOf($anna));
        $this->assertFalse((new Watching)->stop($anna, 's1'));
        $this->assertSame(0, (new Watching)->enforceLimits());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/terminate'));
    }

    public function test_without_tracearr_nothing_is_asked(): void
    {
        app(SiteSettings::class)->set(['tracearr_url' => '']);
        Http::fake();
        $anna = $this->member('anna@example.com', 'anna', maxStreams: 1);

        $this->assertSame([], (new Watching)->streamsOf($anna));
        $this->assertSame(0, (new Watching)->enforceLimits());
        Http::assertNothingSent();
        $this->actingAs($anna)->get('/my-devices')->assertOk(); // Native observations do not require Tracearr.
    }
}
