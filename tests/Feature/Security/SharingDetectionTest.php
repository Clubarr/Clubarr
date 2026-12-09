<?php

namespace Tests\Feature\Security;

use App\Enums\ServerType;
use App\Models\EnforcementAction;
use App\Models\MediaServer;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Security\SharingDetector;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharingDetectionTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private MediaServer $jf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfHour());
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->jf = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Jellyfin', 'url' => 'http://jf.local', 'api_key' => 'k']);
    }

    /** A play from $ip, starting $hoursAgo, lasting $hours. */
    private function play(string $ip, float $hoursAgo, float $hours = 2, ?string $country = null, bool $local = false, string $source = 'live'): void
    {
        static $n = 0;
        $start = now()->subMinutes((int) ($hoursAgo * 60));
        PlaySession::create(['media_server_id' => $this->jf->id, 'user_id' => $this->anna->id, 'source' => $source, 'session_key' => 'p'.(++$n), 'title' => 'Film', 'ip' => $ip,
            'local' => $local, 'country' => $country, 'started_at' => $start, 'last_seen_at' => $start->copy()->addMinutes((int) ($hours * 60)), 'ended_at' => $start->copy()->addMinutes((int) ($hours * 60)),
            'watched_ms' => (int) ($hours * 3_600_000)]);
    }

    private function score(): array
    {
        return app(SharingDetector::class)->score($this->anna);
    }

    public function test_a_household_and_the_lan_are_one_place(): void
    {
        $this->play('81.2.69.10', 5);
        $this->play('81.2.69.77', 4.5); // same /24: the home's other TV, or a new IP from the provider
        $this->play('192.168.1.20', 4.5, 2, null, true);
        $this->play('10.0.0.5', 4.4, 2, null, true);
        $this->assertSame(0, $this->score()['score']);
    }

    public function test_one_odd_moment_is_not_sharing(): void
    {
        $this->play('81.2.69.10', 5);
        $this->play('185.220.101.4', 4.5); // a VPN, once
        $result = $this->score();
        $this->assertSame([15, ['concurrent']], [$result['score'], array_column($result['signals'], 'key')]);
        app(SharingDetector::class)->run();
        $this->assertSame(0, SecurityEvent::count(), 'one signal never opens a case');
    }

    public function test_a_phone_on_mobile_data_is_not_sharing(): void
    {
        foreach (['81.2.69.10', '5.186.1.1', '5.187.2.2', '37.96.3.3', '37.97.4.4', '62.243.5.5', '80.62.6.6', '93.176.7.7'] as $i => $ip) {
            $this->play($ip, 6 * 24 - $i * 12, 1, 'DK');
        }
        $result = $this->score();
        $this->assertSame(['networks'], array_column($result['signals'], 'key'));
        $this->assertLessThan(60, $result['score']);
    }

    public function test_real_signs_add_up_to_a_case_with_explanations_but_no_sanction(): void
    {
        foreach ([1, 2, 3] as $day) {
            $this->play('81.2.69.10', 24 * $day + 3);
            $this->play('203.0.113.'.$day, 24 * $day + 2.5); // someone else, elsewhere, at the same time
        }
        foreach (['198.51.100.1', '198.51.101.1', '198.51.102.1', '198.51.103.1'] as $i => $ip) {
            $this->play($ip, 10 + $i);
        }
        foreach (range(1, 9) as $i) {
            MemberDevice::create(['user_id' => $this->anna->id, 'media_server_id' => $this->jf->id, 'device_key' => 'd'.$i, 'first_seen_at' => now()->subDays(3), 'last_seen_at' => now()->subDay()]);
        }

        app(SharingDetector::class)->run();

        $event = SecurityEvent::sole();
        $this->assertSame('sharing', $event->type);
        $this->assertGreaterThanOrEqual(60, $event->risk);
        $this->assertSame(['concurrent', 'networks', 'devices'], array_column($event->details['signals'], 'key'));
        $this->assertNotEmpty($event->details['signals'][0]['why']);
        $this->assertSame(0, EnforcementAction::count());
        $this->assertNull($this->anna->fresh()->disabled_at);
        $this->assertSame($event->risk, SharingDetector::risk($this->anna)['score']);
    }

    public function test_trusted_devices_do_not_count(): void
    {
        foreach (range(1, 9) as $i) {
            MemberDevice::create(['user_id' => $this->anna->id, 'media_server_id' => $this->jf->id, 'device_key' => 'd'.$i, 'trusted' => $i > 2, 'first_seen_at' => now()->subDays(3), 'last_seen_at' => now()]);
        }
        $this->play('81.2.69.10', 2);
        $this->assertSame(0, $this->score()['score']);
    }

    public function test_impossible_travel_needs_real_distance_and_speed(): void
    {
        $this->play('81.2.69.10', 10, 1, 'DK');
        $this->play('81.2.70.10', 8.5, 1, 'SE'); // a neighbour: country centres are too rough to tell
        $this->play('81.2.71.10', 7, 1, 'US');   // 1.5 hours after Sweden, 7,000 km away
        $this->assertSame(['travel'], array_column(array_filter($this->score()['signals'], fn ($s) => $s['key'] === 'travel'), 'key'));
        $this->assertStringContainsString('SE → US', $this->score()['signals'][array_search('travel', array_column($this->score()['signals'], 'key'))]['why']);
    }

    public function test_imported_history_cannot_inflate_native_account_sharing_risk(): void
    {
        $this->play('81.2.69.10', 5);
        $this->play('185.220.101.4', 4.5, source: 'tracearr');
        $this->play('203.0.113.1', 4.5, source: 'tautulli');
        $this->play('198.51.100.1', 4.5, source: 'history');
        $this->assertSame(0, $this->score()['score']);
        $this->assertSame(4, PlaySession::count());
    }

    public function test_thresholds_are_settings(): void
    {
        app(SiteSettings::class)->set(['security_sharing' => json_encode(['networks_7d' => 1])]);
        $this->play('81.2.69.10', 30);
        $this->play('203.0.113.1', 20);
        $this->assertSame(['networks'], array_column($this->score()['signals'], 'key'));
    }
}
