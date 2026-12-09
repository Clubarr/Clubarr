<?php

namespace Tests\Feature\Security;

use App\Analytics\ActivityCollector;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Contracts\LimitsStreaming;
use App\MediaServers\Data\SessionData;
use App\Models\MediaServer;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\User;
use App\Security\Geo;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SessionFactsTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private MediaServer $jf;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfSecond());
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->jf = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Jellyfin', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna->serverAccounts()->create(['media_server_id' => $this->jf->id, 'remote_id' => 'jf-anna', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
    }

    /** @return array<string, mixed> */
    public static function jellyfin(string $ip = '81.2.69.160:51234', string $device = 'dev-1', string $id = 's1'): array
    {
        return ['Id' => $id, 'UserId' => 'jf-anna', 'UserName' => 'anna', 'Client' => 'Jellyfin Web', 'DeviceName' => 'Firefox', 'DeviceId' => $device, 'RemoteEndPoint' => $ip,
            'NowPlayingItem' => ['Id' => 'm'.$id, 'Name' => 'Arrival', 'Type' => 'Movie', 'MediaStreams' => [['Type' => 'Video', 'Height' => 1080]]],
            'PlayState' => ['IsPaused' => false, 'PlayMethod' => 'DirectPlay']];
    }

    public function test_where_and_on_what_it_plays_is_kept_with_a_device_per_member(): void
    {
        Http::fake(['jf.local/Sessions*' => Http::response([self::jellyfin(), self::jellyfin('[::ffff:192.168.1.20]:8096', 'dev-2', 's2')])]);
        app(ActivityCollector::class)->collect(now());

        $remote = PlaySession::where('session_key', 's1:ms1')->sole();
        $this->assertSame(['81.2.69.160', false, 'dev-1', 's1', null], [$remote->ip, $remote->local, $remote->device_id, $remote->control_id, $remote->country]);
        $this->assertSame(['192.168.1.20', true], [PlaySession::where('session_key', 's2:ms2')->value('ip'), (bool) PlaySession::where('session_key', 's2:ms2')->value('local')]);
        $this->assertSame(2, MemberDevice::where('user_id', $this->anna->id)->count());

        $this->travel(1)->minutes();
        app(ActivityCollector::class)->collect(now());
        $this->assertSame([1, 1], MemberDevice::where('user_id', $this->anna->id)->pluck('plays')->all(), 'the same playback is one play');
    }

    public function test_server_addresses_are_read_safely(): void
    {
        foreach (['1.2.3.4' => '1.2.3.4', '1.2.3.4:80' => '1.2.3.4', '[2a00:1450::1]:443' => '2a00:1450::1', '::ffff:10.0.0.2' => '10.0.0.2', 'not-an-ip' => null, '' => null] as $in => $out) {
            $this->assertSame($out, SessionData::cleanIp($in), $in);
        }
        $this->assertTrue(SessionData::isLocalIp('100.101.1.2'), 'CGNAT / Tailscale');
        $this->assertFalse(SessionData::isLocalIp('81.2.69.160'));
    }

    public function test_geolocation_is_off_by_default_and_local_when_on(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'geo');
        file_put_contents($csv, "81.2.69.0,81.2.69.255,GB\n2a00:1450::,2a00:1450:ffff:ffff:ffff:ffff:ffff:ffff,IE\nbad,line,XX\n");
        $this->artisan('clubarr:geo-import', ['file' => $csv])->assertSuccessful();
        $this->assertNull(Geo::country('81.2.69.160'), 'off until the admin turns it on');

        app(SiteSettings::class)->set(['security_geo' => '1']);
        $this->assertSame(['GB', 'IE', null, null], [Geo::country('81.2.69.160'), Geo::country('2a00:1450::99'), Geo::country('81.2.70.1'), Geo::country('192.168.1.2')]);
        $this->assertEqualsWithDelta(800, Geo::distanceKm('DK', 'GB'), 100);
        Http::assertNothingSent();
    }

    public function test_jellyfin_and_emby_can_stop_message_and_limit_but_plex_only_stops(): void
    {
        Http::fake(['jf.local/Users/jf-anna' => Http::response(['Policy' => ['IsAdministrator' => false, 'EnableVideoPlaybackTranscoding' => true]]), 'jf.local/*' => Http::response('', 204)]);
        $driver = $this->jf->driver();
        $driver->stopSession('s1', 'Too many streams');
        $driver->limitStreaming('jf-anna', ['transcode' => false, 'direct_stream' => true, 'max_bitrate_kbps' => 8000]);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://jf.local/Sessions/s1/Message' && $r['Text'] === 'Too many streams');
        Http::assertSent(fn (Request $r) => $r->url() === 'http://jf.local/Sessions/s1/Playing/Stop');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/Users/jf-anna/Policy') && $r['EnableVideoPlaybackTranscoding'] === false && $r['EnablePlaybackRemuxing'] === true && $r['RemoteClientBitrateLimit'] === 8_000_000);

        $plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Plex', 'url' => 'http://plex.local', 'api_key' => 'k', 'settings' => ['machine_id' => 'm1']]);
        $this->assertInstanceOf(ControlsSessions::class, $plex->driver());
        $this->assertNotInstanceOf(LimitsStreaming::class, $plex->driver());
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        $this->assertInstanceOf(ControlsSessions::class, $silo->driver()); // Runtime opt-in and capability are still required.
    }

    public function test_ips_and_old_devices_are_forgotten_after_their_retention(): void
    {
        $old = PlaySession::create(['media_server_id' => $this->jf->id, 'user_id' => $this->anna->id, 'source' => 'live', 'session_key' => 'old', 'title' => 'x', 'ip' => '81.2.69.160', 'country' => 'GB', 'started_at' => now()->subDays(40), 'last_seen_at' => now()->subDays(40)]);
        $new = PlaySession::create(['media_server_id' => $this->jf->id, 'user_id' => $this->anna->id, 'source' => 'live', 'session_key' => 'new', 'title' => 'x', 'ip' => '81.2.69.161', 'started_at' => now()->subDay(), 'last_seen_at' => now()]);
        $device = ['user_id' => $this->anna->id, 'media_server_id' => $this->jf->id, 'first_seen_at' => now()->subYear()];
        MemberDevice::create($device + ['device_key' => 'a', 'last_seen_at' => now()->subDays(200), 'last_ip' => '1.1.1.1']);
        MemberDevice::create($device + ['device_key' => 'b', 'last_seen_at' => now()->subDays(200), 'trusted' => true, 'last_ip' => '1.1.1.1']);

        $this->artisan('clubarr:security-cleanup')->assertSuccessful();

        $this->assertSame([null, null, '81.2.69.161'], [$old->fresh()->ip, $old->fresh()->country, $new->fresh()->ip]);
        $this->assertSame(['b'], MemberDevice::pluck('device_key')->all(), 'trusted devices are kept');
        $this->assertNull(MemberDevice::sole()->last_ip);
    }
}
