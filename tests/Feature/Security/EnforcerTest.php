<?php

namespace Tests\Feature\Security;

use App\Analytics\ActivityCollector;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\AccessPolicy;
use App\Models\AuditLog;
use App\Models\EnforcementAction;
use App\Models\MediaServer;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Security\Enforcer;
use App\Security\StreamingLimits;
use App\Services\MemberAdmin;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EnforcerTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private MediaServer $jf;

    private array $remoteSessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfMinute());
        Http::fake(['jf.local/Sessions?*' => fn () => Http::response(array_values($this->remoteSessions)), 'jf.local/Users/*' => Http::response(['Policy' => ['IsAdministrator' => false]]), 'jf.local/*' => Http::response('', 204), '*' => Http::response('', 204)]);
        $this->jf = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Jellyfin', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna = $this->member('Anna');
    }

    private function member(string $name): User
    {
        $user = User::create(['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'Member-pass-1']);
        $user->serverAccounts()->create(['media_server_id' => $this->jf->id, 'remote_id' => 'jf-'.$name, 'remote_username' => $name, 'status' => AccountStatus::Active]);

        return $user;
    }

    private function streams(User $user, int $count = 2, ?MediaServer $server = null): void
    {
        for ($i = 0; $i < $count; $i++) {
            $control = 'sess'.$user->id.$i;
            $item = uniqid();
            PlaySession::create(['media_server_id' => ($server ?? $this->jf)->id, 'user_id' => $user->id, 'source' => 'live', 'session_key' => $control.':'.$item, 'title' => 'Film '.$i,
                'control_id' => $control, 'started_at' => now()->subMinutes(10 - $i), 'last_seen_at' => now()]);
            if ($server === null || $server->id === $this->jf->id) {
                $this->remoteSessions[$control] = ['Id' => $control, 'UserId' => 'jf-'.$user->name, 'NowPlayingItem' => ['Id' => $item, 'Type' => 'Movie', 'Name' => 'Film '.$i]];
            }
        }
    }

    private function policy(array $actions = [], array $extra = []): AccessPolicy
    {
        return AccessPolicy::create(['name' => 'One stream', 'scope' => 'global', 'rules' => ['max_streams' => 1], 'actions' => $actions + AccessPolicy::defaultActions()] + $extra);
    }

    private function enforce(): array
    {
        return app(Enforcer::class)->run();
    }

    public function test_only_current_verified_native_sessions_can_trigger_a_policy(): void
    {
        $this->policy(['grace_minutes' => 0], ['mode' => 'enforce']);
        $this->streams($this->anna);
        $rows = PlaySession::query()->orderBy('id')->get();
        $snapshot = ['at' => now()->toIso8601String(), 'servers' => [
            $this->jf->id => ['state' => 'ok', 'source' => 'native', 'streams' => 1],
        ], 'sessions' => [
            ['serverId' => $this->jf->id, 'key' => $rows[0]->session_key, 'userId' => 'jf-Anna', 'memberId' => $this->anna->id],
        ]];
        Cache::put(ActivityCollector::LIVE, $snapshot, 600);
        $this->assertSame(0, $this->enforce()['events']);
        $snapshot['servers'][$this->jf->id]['streams'] = 2;
        $snapshot['sessions'][] = ['serverId' => $this->jf->id, 'key' => $rows[1]->session_key, 'userId' => 'jf-Anna', 'memberId' => $this->anna->id];
        Cache::put(ActivityCollector::LIVE, $snapshot, 600);
        $this->assertSame(1, $this->enforce()['events']);
        $this->anna->serverAccounts()->delete();
        $this->assertSame(0, $this->enforce()['events']);
    }

    public function test_automatic_stop_rechecks_current_provider_owner_and_playback(): void
    {
        $this->policy(['grace_minutes' => 0, 'ladder' => [['at' => 1, 'do' => ['stop_stream']]]], ['mode' => 'enforce']);
        $this->streams($this->anna);
        $bob = $this->member('Bob');
        $this->remoteSessions['sess'.$this->anna->id.'1']['UserId'] = 'jf-'.$bob->name;
        $this->enforce();
        $this->assertSame('skipped', EnforcementAction::sole()->status);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/Playing/Stop'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/Sessions?'));
    }

    public function test_a_new_policy_only_watches_and_never_stops_anything(): void
    {
        $policy = AccessPolicy::create(['name' => 'Default', 'rules' => ['max_streams' => 1], 'actions' => ['grace_minutes' => 0, 'ladder' => [['at' => 1, 'do' => ['stop_stream', 'suspend']]]]]);
        $this->assertSame('monitor', $policy->fresh()->mode, 'monitor is the default');
        $this->streams($this->anna);

        $this->enforce();

        $this->assertSame(1, SecurityEvent::count());
        $this->assertSame(['monitor', 'monitor'], EnforcementAction::pluck('status')->all());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/Playing/Stop') || str_contains($r->url(), '/Policy'));
        $this->assertNull($this->anna->fresh()->disabled_at);
        $this->assertTrue(AuditLog::where('action', 'security.violation')->exists());
    }

    public function test_a_violation_must_last_the_grace_period_and_is_one_event(): void
    {
        $this->policy(['grace_minutes' => 3], ['mode' => 'enforce']);
        $this->streams($this->anna);
        $this->enforce();
        $this->travel(1)->minutes();
        PlaySession::query()->update(['last_seen_at' => now()]);
        $this->enforce();
        $this->assertSame([1, 0], [SecurityEvent::count(), EnforcementAction::count()], 'not yet');

        $this->travel(3)->minutes();
        PlaySession::query()->update(['last_seen_at' => now()]);
        $this->enforce();
        $this->assertSame(['record'], EnforcementAction::pluck('action')->all());
        $this->assertSame(1, SecurityEvent::sole()->count);
    }

    public function test_repeats_climb_the_ladder_up_to_stopping_the_newest_stream(): void
    {
        $this->policy(['grace_minutes' => 0, 'cooldown_minutes' => 0], ['mode' => 'enforce']);
        foreach ([1, 2, 3] as $episode) {
            $this->streams($this->anna);
            $this->enforce();
            PlaySession::query()->update(['ended_at' => now()]);
            $this->travel(10)->minutes();
        }
        $this->assertSame(['record', 'warn_member', 'notify_admins', 'stop_stream'], EnforcementAction::orderBy('id')->pluck('action')->all());
        Http::assertSent(fn (Request $r) => preg_match('#/Sessions/sess\d+1/Playing/Stop$#', $r->url()) === 1);
        Http::assertNotSent(fn (Request $r) => preg_match('#/Sessions/sess\d+0/Playing/Stop$#', $r->url()) === 1);
        $this->assertSame(3, SecurityEvent::sole()->count);
    }

    public function test_dry_run_records_what_it_would_do(): void
    {
        $this->policy(['grace_minutes' => 0, 'ladder' => [['at' => 1, 'do' => ['stop_stream']]]], ['mode' => 'enforce', 'dry_run' => true]);
        $this->streams($this->anna);
        $this->enforce();
        $this->assertSame('dry_run', EnforcementAction::sole()->status);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/Playing/Stop'));
    }

    public function test_sanctions_need_the_switch_the_policy_and_approval(): void
    {
        $ladder = ['grace_minutes' => 0, 'ladder' => [['at' => 1, 'do' => ['suspend']]]];
        $policy = $this->policy($ladder, ['mode' => 'enforce']);
        $this->streams($this->anna);
        $this->enforce();
        $this->assertSame('skipped', EnforcementAction::sole()->status, 'the global switch is off');

        app(SiteSettings::class)->set(['security_auto_sanctions' => '1']);
        $policy->update(['actions' => ['allow_sanctions' => true] + $ladder + AccessPolicy::defaultActions()]);
        SecurityEvent::query()->update(['status' => 'resolved']);
        $this->enforce();
        $this->assertSame('awaiting', EnforcementAction::latest('id')->first()->status, 'approval by default');
        $this->assertNull($this->anna->fresh()->disabled_at);
    }

    public function test_an_approved_style_suspension_signs_out_and_ends_by_itself(): void
    {
        app(SiteSettings::class)->set(['security_auto_sanctions' => '1']);
        $this->policy(['grace_minutes' => 0, 'allow_sanctions' => true, 'approval' => false, 'suspend_hours' => 2, 'ladder' => [['at' => 1, 'do' => ['suspend']]]], ['mode' => 'enforce']);
        DB::table('sessions')->insert(['id' => 'web1', 'user_id' => $this->anna->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $this->streams($this->anna);
        $this->enforce();

        $suspension = EnforcementAction::where('action', 'suspend')->sole();
        $this->assertSame('done', $suspension->status);
        $this->assertNotNull($this->anna->fresh()->disabled_at);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->anna->id)->count());
        $this->assertSame(AccountStatus::Disabled, $this->anna->serverAccounts()->sole()->status);

        $this->travel(1)->hours();
        $this->assertSame(0, app(Enforcer::class)->reactivate());
        $this->travel(2)->hours();
        $this->assertSame(1, app(Enforcer::class)->reactivate());
        $this->assertNull($this->anna->fresh()->disabled_at);
        $this->assertTrue(AuditLog::where('action', 'security.reactivated')->exists());

        PlaySession::query()->update(['last_seen_at' => now()]);
        SecurityEvent::query()->update(['status' => 'resolved']);
        $this->enforce();
        $this->assertSame('skipped', EnforcementAction::where('action', 'suspend')->latest('id')->first()->status, 'once a day at most');
    }

    public function test_a_suspension_never_undoes_an_admins_own_disable(): void
    {
        app(SiteSettings::class)->set(['security_auto_sanctions' => '1']);
        $this->policy(['grace_minutes' => 0, 'allow_sanctions' => true, 'approval' => false, 'suspend_hours' => 1, 'ladder' => [['at' => 1, 'do' => ['suspend']]]], ['mode' => 'enforce']);
        $this->streams($this->anna);
        $this->enforce();
        $this->travel(5)->minutes();
        app(MemberAdmin::class)->disable($this->anna->fresh()); // an admin decides to keep them out
        $this->travel(2)->hours();
        $this->assertSame(0, app(Enforcer::class)->reactivate());
        $this->assertNotNull($this->anna->fresh()->disabled_at);

        $bob = $this->member('Bob');
        app(MemberAdmin::class)->disable($bob);
        $this->assertSame('skipped', app(Enforcer::class)->sanction('suspend', $bob->fresh(), null, null, now())->status, 'already disabled: no reversible suspension');
    }

    public function test_many_members_at_once_are_held_and_admins_and_exempt_members_are_never_touched(): void
    {
        app(SiteSettings::class)->set(['security_auto_sanctions' => '1']);
        $exempt = $this->member('Exempt');
        $this->policy(['grace_minutes' => 0, 'allow_sanctions' => true, 'approval' => false, 'ladder' => [['at' => 1, 'do' => ['suspend']]]], ['mode' => 'enforce', 'exempt_user_ids' => [$exempt->id]]);
        $admin = $this->member('Boss');
        $admin->forceFill(['is_admin' => true])->save();
        foreach ([$this->anna, $exempt, $admin, ...array_map(fn ($n) => $this->member('M'.$n), range(1, 5))] as $user) {
            $this->streams($user);
        }
        $this->enforce();

        $this->assertSame(6, EnforcementAction::where('status', 'awaiting')->count());
        $this->assertSame(0, EnforcementAction::whereIn('user_id', [$exempt->id, $admin->id])->count());
        $this->assertSame(0, User::whereNotNull('disabled_at')->count());
        $this->assertTrue(AuditLog::where('action', 'security.sweep_held')->exists());
    }

    public function test_a_server_that_cant_stop_streams_is_marked_watched_only(): void
    {
        $plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Plex', 'url' => 'http://plex.local', 'api_key' => 'k', 'settings' => ['machine_id' => 'm']]);
        $this->policy(['grace_minutes' => 0, 'ladder' => [['at' => 1, 'do' => ['stop_stream']]]], ['mode' => 'enforce']);
        $this->streams($this->anna, 2, $plex);
        PlaySession::query()->update(['control_id' => null]); // e.g. an old Plex without a session id
        $this->enforce();
        $this->assertSame('skipped', EnforcementAction::sole()->status);
        $this->assertStringContainsString('watched only', EnforcementAction::sole()->reason);
    }

    public function test_a_blocked_device_is_stopped_once(): void
    {
        $this->streams($this->anna, 1);
        MemberDevice::create(['user_id' => $this->anna->id, 'media_server_id' => $this->jf->id, 'device_key' => MemberDevice::keyFor($this->jf->id, null, null, null), 'blocked' => true,
            'first_seen_at' => now(), 'last_seen_at' => now()]);
        $this->enforce();
        $this->enforce();
        $this->assertSame(['done'], EnforcementAction::pluck('status')->all());
        $this->assertSame('device', SecurityEvent::sole()->type);
    }

    public function test_jellyfin_enforces_transcode_rules_itself_but_only_from_enforcing_policies(): void
    {
        AccessPolicy::create(['name' => 'No transcode', 'rules' => ['transcode' => false, 'max_bitrate_kbps' => 8000], 'actions' => [], 'mode' => 'monitor']);
        $this->assertSame([], app(StreamingLimits::class)->apply($this->anna)['applied']);
        AccessPolicy::query()->update(['mode' => 'enforce']);
        $this->assertSame(['Jellyfin'], app(StreamingLimits::class)->apply($this->anna->fresh())['applied']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/Users/jf-Anna/Policy') && $r['EnableVideoPlaybackTranscoding'] === false && $r['RemoteClientBitrateLimit'] === 8_000_000 && ! isset($r['EnablePlaybackRemuxing']));
    }

    public function test_review_fixes_ladder_partial_suspension_cleanup_and_held_approvals(): void
    {
        // Breaking two rules at once is two problems at step one, not a jump up the ladder.
        AccessPolicy::create(['name' => 'Strict', 'rules' => ['max_streams' => 1, 'max_transcodes' => 0], 'actions' => ['grace_minutes' => 0] + AccessPolicy::defaultActions(), 'mode' => 'enforce']);
        $this->streams($this->anna);
        PlaySession::query()->update(['decision' => 'transcode']);
        $this->enforce();
        $this->assertSame(['record', 'record'], EnforcementAction::pluck('action')->all());

        // Two playbacks breaking one per-playback rule are both acted on.
        AccessPolicy::query()->update(['rules' => ['transcode' => false], 'actions' => ['grace_minutes' => 0, 'cooldown_minutes' => 0, 'ladder' => [['at' => 1, 'do' => ['stop_stream']]]] + AccessPolicy::defaultActions()]);
        SecurityEvent::query()->update(['status' => 'resolved']);
        $this->enforce();
        $this->assertSame(2, count(EnforcementAction::where('action', 'stop_stream')->latest('id')->first()->details['stopped']));

        // A suspension where a server refused still ends by itself.
        $broken = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Broken', 'url' => 'http://broken.local', 'api_key' => 'k']);
        Http::swap(new Factory); // start from no fakes: setUp's catch-all would answer for this host too
        Http::fake(['broken.local/*' => Http::response('nope', 500), '*' => Http::response('', 204)]);
        app(SiteSettings::class)->set(['security_auto_sanctions' => '1']);
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $bob->serverAccounts()->create(['media_server_id' => $broken->id, 'remote_id' => 'jf-bob', 'remote_username' => 'bob', 'status' => AccountStatus::Active]);
        $done = app(Enforcer::class)->sanction('suspend', $bob, new AccessPolicy(['actions' => ['suspend_hours' => 1]]), null, now());
        $this->assertSame('done', $done->status);
        $this->assertStringContainsString('Some servers failed', $done->reason);

        // Retention never deletes a suspension still to be ended, or a held action.
        $held = EnforcementAction::create(['user_id' => $this->anna->id, 'action' => 'revoke', 'status' => 'awaiting']);
        EnforcementAction::query()->update(['created_at' => now()->subDays(400)]);
        $this->artisan('clubarr:security-cleanup');
        $this->assertTrue(EnforcementAction::whereKey($done->id)->exists());
        $this->assertTrue(EnforcementAction::whereKey($held->id)->exists());
        $this->travel(2)->hours();
        $this->assertSame(1, app(Enforcer::class)->reactivate());

        // Approving a held suspension that can't run (already suspended today) closes it.
        $again = EnforcementAction::create(['user_id' => $bob->id, 'action' => 'suspend', 'status' => 'awaiting']);
        EnforcementAction::whereKey($done->id)->update(['created_at' => now()->subHours(2)]);
        app(Enforcer::class)->sanction('suspend', $bob->fresh(), null, null, now(), $again);
        $this->assertSame('declined', $again->fresh()->status);
    }

    public function test_a_sharing_case_seen_every_hour_is_one_episode(): void
    {
        foreach ([0, 1, 2] as $hour) {
            app(Enforcer::class)->event($this->anna, 'sharing', 'sharing', null, null, 'Possible sharing', [], now()->addHours($hour), 70);
        }
        $this->assertSame(1, SecurityEvent::sole()->count);
    }
}
