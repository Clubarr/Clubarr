<?php

namespace Tests\Feature\Security;

use App\Enums\ServerType;
use App\Models\AccessPolicy;
use App\Models\MediaServer;
use App\Models\MemberDevice;
use App\Models\MemberGroup;
use App\Models\PlaySession;
use App\Models\User;
use App\Security\Network;
use App\Security\PolicyEngine;
use App\Security\Rules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PolicyEngineTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private MediaServer $jf;

    private MediaServer $plex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-05-05 20:00:00')); // a Wednesday evening
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->jf = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Jellyfin', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Plex', 'url' => 'http://plex.local', 'api_key' => 'k', 'settings' => ['machine_id' => 'm']]);
    }

    private function policy(array $rules, string $scope = 'global', array $extra = []): AccessPolicy
    {
        return AccessPolicy::create(['name' => $scope.' '.hash('sha256', json_encode($rules, JSON_THROW_ON_ERROR)), 'scope' => $scope, 'rules' => $rules, 'actions' => []] + $extra);
    }

    private function play(MediaServer $server, array $extra = [], int $minutesAgo = 10): PlaySession
    {
        static $n = 0;
        $n++;

        return PlaySession::create($extra + ['media_server_id' => $server->id, 'user_id' => $this->anna->id, 'source' => 'live', 'session_key' => 'k'.$n, 'title' => 'Film',
            'decision' => 'direct_play', 'started_at' => now()->subMinutes($minutesAgo), 'last_seen_at' => now()]);
    }

    private function engine(): PolicyEngine
    {
        return new PolicyEngine;
    }

    public function test_the_most_specific_policy_wins_then_priority_then_the_newest(): void
    {
        $group = MemberGroup::create(['name' => 'Family', 'color' => 'blue']);
        $this->anna->groups()->attach($group);
        $this->policy(['max_streams' => 1, 'max_height' => 720]);
        $this->policy(['max_streams' => 2], 'group', ['scope_id' => $group->id]);
        $this->policy(['max_streams' => 3], 'group', ['scope_id' => $group->id, 'priority' => 5]);
        $this->policy(['max_streams' => 9], 'group', ['scope_id' => $group->id, 'enabled' => false]);

        $rules = $this->engine()->effective($this->anna)['rules'];
        $this->assertSame([3, 720], [$rules['max_streams']['value'], $rules['max_height']['value']]);

        $this->policy(['max_streams' => 4], 'member', ['scope_id' => $this->anna->id]);
        $this->assertSame(4, $this->engine()->effective($this->anna)['rules']['max_streams']['value'], 'an individual exception wins');

        $this->policy(['max_streams' => 1], 'membership', ['scope_value' => 'unlimited']);
        $this->assertSame(4, $this->engine()->effective($this->anna)['rules']['max_streams']['value']);
        $this->anna->forceFill(['access_expires_at' => now()->addMonth()])->save();
        $this->assertSame('timed', PolicyEngine::membership($this->anna->fresh()));
    }

    public function test_exempt_members_and_admins_are_not_covered(): void
    {
        $this->policy(['max_streams' => 1], 'global', ['exempt_user_ids' => [$this->anna->id]]);
        $this->assertSame([], $this->engine()->effective($this->anna)['rules']);
        $admin = User::create(['name' => 'Admin', 'email' => 'a@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $this->assertSame([], $this->engine()->effective($admin)['rules']);
    }

    public function test_streams_and_transcodes_are_counted_and_the_newest_are_the_ones_over(): void
    {
        $this->policy(['max_streams' => 2, 'max_transcodes' => 0]);
        $oldest = $this->play($this->jf, [], 30);
        $this->play($this->jf, [], 20);
        $newest = $this->play($this->plex, ['decision' => 'transcode'], 5);

        $found = collect($this->engine()->violations($this->anna, PlaySession::all()))->keyBy('rule');
        $this->assertSame([$newest->id], collect($found['max_streams']['sessions'])->pluck('id')->all());
        $this->assertSame([$newest->id], collect($found['max_transcodes']['sessions'])->pluck('id')->all());
        $this->assertFalse(collect($found['max_streams']['sessions'])->contains('id', $oldest->id));
    }

    public function test_a_servers_own_limit_counts_only_that_server(): void
    {
        $this->policy(['max_streams' => 1], 'server', ['scope_id' => $this->plex->id]);
        $this->play($this->jf);
        $this->play($this->jf);
        $this->play($this->plex);
        $this->assertSame([], $this->engine()->violations($this->anna, PlaySession::all()));
        $this->play($this->plex);
        $this->assertSame(['max_streams'], array_column($this->engine()->violations($this->anna, PlaySession::all()), 'rule'));
    }

    public function test_per_playback_rules(): void
    {
        $this->policy(['direct_stream' => false, 'transcode' => false, 'max_height' => 1080, 'max_bitrate_kbps' => 20000, 'servers' => [$this->jf->id], 'libraries' => ['Films'],
            'ip_deny' => ['203.0.113.0/24'], 'countries_allow' => ['DK'], 'hours' => ['days' => [1, 2, 3, 4, 5], 'from' => '08:00', 'to' => '22:00']]);
        $ok = $this->play($this->jf, ['library' => 'films', 'height' => 1080, 'bitrate_kbps' => 8000, 'ip' => '81.2.69.1', 'country' => 'DK']);
        $this->assertSame([], $this->engine()->violations($this->anna, collect([$ok])));

        $bad = $this->play($this->plex, ['decision' => 'transcode', 'library' => 'Kids', 'height' => 2160, 'bitrate_kbps' => 60000, 'ip' => '203.0.113.9', 'country' => 'SE']);
        $rules = array_column($this->engine()->violations($this->anna, collect([$bad])), 'rule');
        sort($rules);
        $this->assertSame(['countries_allow', 'ip_deny', 'libraries', 'max_bitrate_kbps', 'max_height', 'servers', 'transcode'], $rules);

        $this->travelTo(Carbon::parse('2027-05-08 20:00:00')); // Saturday
        $this->assertContains('hours', array_column($this->engine()->violations($this->anna, collect([$ok->fresh()])), 'rule'));
    }

    public function test_a_lan_playback_never_breaks_an_ip_allow_list(): void
    {
        $this->policy(['ip_allow' => ['81.2.69.0/24']]);
        $this->assertSame([], $this->engine()->violations($this->anna, collect([$this->play($this->jf, ['ip' => '192.168.1.5', 'local' => true])])));
        $this->assertSame(['ip_allow'], array_column($this->engine()->violations($this->anna, collect([$this->play($this->jf, ['ip' => '8.8.8.8', 'local' => false])])), 'rule'));
    }

    public function test_too_many_devices_flags_only_the_newest_devices(): void
    {
        $this->policy(['max_devices' => 1]);
        $old = $this->play($this->jf, ['device_id' => 'tv'], 30);
        $new = $this->play($this->jf, ['device_id' => 'phone'], 5);
        foreach ([['tv', 10], ['phone', 1]] as [$id, $days]) {
            MemberDevice::create(['user_id' => $this->anna->id, 'media_server_id' => $this->jf->id, 'device_key' => MemberDevice::keyFor($this->jf->id, $id, null, null),
                'first_seen_at' => now()->subDays($days), 'last_seen_at' => now()]);
        }
        $found = $this->engine()->violations($this->anna, PlaySession::all());
        $this->assertSame([$new->id], collect($found[0]['sessions'])->pluck('id')->all());
    }

    public function test_hours_over_midnight_and_rule_values_are_checked(): void
    {
        $window = ['days' => [5], 'from' => '18:00', 'to' => '02:00']; // Friday evening into the night
        $this->assertTrue(PolicyEngine::withinHours($window, Carbon::parse('2027-05-07 23:00')));
        $this->assertTrue(PolicyEngine::withinHours($window, Carbon::parse('2027-05-08 01:30')));
        $this->assertFalse(PolicyEngine::withinHours($window, Carbon::parse('2027-05-08 03:00')));
        // The club's time zone, not the server's UTC: 18:30 in Copenhagen is 16:30 UTC in summer.
        $this->assertTrue(PolicyEngine::withinHours(['days' => [5], 'from' => '18:00', 'to' => '23:00', 'tz' => 'Europe/Copenhagen'], Carbon::parse('2027-05-07 16:30', 'UTC')));
        $this->assertFalse(PolicyEngine::withinHours(['days' => [5], 'from' => '18:00', 'to' => '23:00', 'tz' => 'Europe/Copenhagen'], Carbon::parse('2027-05-07 21:30', 'UTC')));

        [$clean, $errors] = Rules::clean(['max_streams' => '2', 'ip_deny' => ['10.0.0.0/8', 'nope'], 'countries_allow' => ['DK'], 'hours' => ['days' => [9], 'from' => '8', 'to' => 'x'], 'made_up' => 1, 'transcode' => '0']);
        $this->assertSame(['max_streams' => 2, 'countries_allow' => ['DK'], 'transcode' => false], $clean);
        $this->assertSame('UTC', Rules::clean(['hours' => ['days' => [1], 'from' => '08:00', 'to' => '09:00']])[0]['hours']['tz'], 'the container TZ by default (UTC in tests)');
        $this->assertCount(2, $errors);
        $this->assertTrue(Network::inCidr('2001:db8::5', '2001:db8::/32'));
        $this->assertFalse(Network::inCidr('10.1.0.1', '10.0.0.0/16'));
        $this->assertSame(['81.2.69.x', '81.2.69.0/24'], [Network::mask('81.2.69.160'), Network::household('81.2.69.160')]);
    }

    public function test_enforcement_is_honest_per_server_type(): void
    {
        $this->assertSame(['server', 'stop', 'stop', 'monitor'], [Rules::enforcement('transcode', ServerType::Jellyfin), Rules::enforcement('transcode', ServerType::Plex),
            Rules::enforcement('max_streams', ServerType::Emby), Rules::enforcement('max_streams', ServerType::Silo)]);
    }
}
