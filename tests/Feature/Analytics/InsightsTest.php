<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityCollector;
use App\Analytics\AutomationAnalytics;
use App\Analytics\MediaAnalytics;
use App\Analytics\MemberAnalytics;
use App\Analytics\Monitor;
use App\Analytics\Period;
use App\Analytics\Reports;
use App\Analytics\RequestAnalytics;
use App\Analytics\ServerHealth;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\ActivitySample;
use App\Models\Alert;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\ServerCheck;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Models\WorkflowRunStep;
use App\Notifications\AnalyticsReportMail;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $anna;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = $this->staff(null, 'admin@example.com');
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k', 'settings' => ['version' => '10.11.2']]);
    }

    private function staff(?string $role, string $email): User
    {
        $user = new User(['name' => 'Staff', 'email' => $email, 'password' => 'Staff-pass-1234']);
        $user->is_admin = true;
        $user->admin_role = $role;
        $user->save();

        return $user;
    }

    private function as(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function play(array $attributes = []): PlaySession
    {
        return PlaySession::create($attributes + ['media_server_id' => $this->server->id, 'source' => 'live', 'session_key' => uniqid('', true), 'title' => 'Arrival',
            'media_type' => 'movie', 'started_at' => now()->subHours(2), 'last_seen_at' => now()->subHour(), 'watched_ms' => 3_600_000, 'decision' => 'direct_play', 'client' => 'Jellyfin Web']);
    }

    public function test_each_page_needs_its_permission(): void
    {
        $this->as($this->staff(AdminRole::MODERATOR, 'mod@example.com'));
        $this->studio('/admin/analytics', 'AdminAnalytics');
        $this->studio('/admin/analytics/members', 'AdminMemberAnalytics');
        $this->studio('/admin/reports', 'AdminReports');
        $this->get('/admin/analytics/live')->assertForbidden();
        $this->get('/admin/analytics/servers')->assertForbidden();
        $this->get('/admin/alert-center')->assertForbidden();
        $this->get('/admin/analytics/automation')->assertForbidden(); // workflows are automation.manage
        $sections = array_keys(app(Reports::class)->build(Period::of('7d'), User::where('email', 'mod@example.com')->sole())['sections']);
        $this->assertSame(['streaming', 'members', 'requests'], $sections, 'no server, integration, alert or automation details without those permissions');

        $this->as($this->staff(AdminRole::OPERATOR, 'op@example.com'));
        $this->studio('/admin/analytics/live', 'AdminLiveActivity');
        $this->studio('/admin/analytics/servers', 'AdminServerHealth');
        $this->studio('/admin/alert-center', 'AdminAlertCenter');
        $this->get('/admin/analytics/members/'.$this->anna->id)->assertForbidden(); // no members.view
        $this->post('/admin/alert-center/rules', [])->assertForbidden(); // settings only

        $this->as($this->staff(AdminRole::SUPPORT, 'sup@example.com'))->get('/admin/analytics')->assertForbidden();
        $this->assertNotSame(200, $this->as($this->anna)->get('/admin/analytics')->status());
    }

    public function test_media_numbers_come_from_stored_plays_and_never_invent_watch_time(): void
    {
        $this->play(['user_id' => $this->anna->id]);
        $this->play(['title' => 'Dark', 'media_type' => 'episode', 'decision' => 'transcode', 'remote_user' => 'guest']);
        $this->play(['title' => 'Arrival', 'source' => 'history', 'watched_ms' => null, 'decision' => null]);
        $this->play(['started_at' => now()->subDays(10), 'last_seen_at' => now()->subDays(10)]);
        foreach ([[2, 1], [3, 2]] as $i => [$streams, $bw]) {
            ActivitySample::create(['media_server_id' => $this->server->id, 'sampled_at' => now()->subMinutes(30 + $i), 'streams' => $streams, 'transcodes' => 1, 'direct_streams' => 0, 'direct_plays' => 1, 'bandwidth_kbps' => $bw * 1000]);
        }

        $s = app(MediaAnalytics::class)->summary(Period::of('7d'));

        $this->assertSame(['plays' => 3, 'hours' => 2.0, 'users' => 2, 'peakStreams' => 3, 'peakBandwidthKbps' => 2000, 'avgBandwidthKbps' => 1500], $s['totals']);
        $this->assertSame(1, $s['previous']['plays']);
        $this->assertSame(['Arrival', 2], [$s['titles'][0]['name'], $s['titles'][0]['plays']]);
        $this->assertSame(['direct_play' => 1, 'direct_stream' => 0, 'transcode' => 1, 'unknown' => 1], $s['decisions']);
        $this->assertEquals(['live' => 2, 'history' => 1], $s['sources']);
        $this->assertSame(3, array_sum(array_column($s['heatmap'], 2)));

        $empty = app(MediaAnalytics::class)->summary(Period::of('24h'), 999);
        $this->assertSame([0, null, null], [$empty['totals']['plays'], $empty['totals']['hours'], $empty['totals']['peakStreams']], 'no data reads "not available", not 0');
    }

    public function test_watch_time_coverage_is_counted_within_server_scope(): void
    {
        $this->play();
        $this->play(['watched_ms' => null]);
        $this->play(['started_at' => now()->subDays(10)]);
        $summary = app(MediaAnalytics::class)->summary(Period::of('7d'), $this->server->id);
        $this->assertSame(['watchTimeKnown' => 1, 'plays' => 2], $summary['coverage']);
    }

    public function test_media_totals_use_one_play_aggregate_and_preserve_known_zero(): void
    {
        $this->play(['watched_ms' => 0, 'user_id' => $this->anna->id]);
        $this->play(['watched_ms' => null, 'user_id' => $this->anna->id]);
        $this->play(['watched_ms' => null, 'remote_user' => 'guest']);
        $this->play(['watched_ms' => null, 'remote_user' => 'guest']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $totals = app(MediaAnalytics::class)->totals(Period::of('7d'), $this->server->id);
            $queries = collect(DB::getQueryLog())->filter(fn ($row) => str_contains(strtolower($row['query']), 'play_sessions'));
            $this->assertCount(1, $queries);
            $this->assertSame([4, 0.0, 2], [$totals['plays'], $totals['hours'], $totals['users']]);
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_custom_period_rejects_impossible_calendar_dates(): void
    {
        $request = Request::create('/admin/analytics', 'GET', ['range' => 'custom', 'from' => '2026-02-30', 'to' => '2026-03-10']);
        $this->assertSame('7d', Period::fromRequest($request)->range);
    }

    public function test_report_export_selects_only_an_authorized_section(): void
    {
        $this->as($this->staff(AdminRole::MODERATOR, 'report-mod@example.com'));
        $report = json_decode($this->get('/admin/reports/export?range=7d&format=json&section=members')->assertOk()->streamedContent(), true);
        $this->assertSame(['members'], array_keys($report['sections']));
        $restricted = json_decode($this->get('/admin/reports/export?range=7d&format=json&section=servers')->assertOk()->streamedContent(), true);
        $this->assertEmpty($restricted['sections']);
    }

    public function test_large_histories_are_summed_in_the_database_with_few_queries(): void
    {
        $this->travelTo(now()->startOfSecond());
        $rows = [];
        for ($i = 0; $i < 20000; $i++) {
            $at = now()->subMinutes(($i + 1) * 4);
            $rows[] = ['media_server_id' => $this->server->id, 'source' => 'live', 'session_key' => 'k'.$i, 'title' => 'T'.($i % 300), 'media_type' => 'movie',
                'started_at' => $at, 'last_seen_at' => $at, 'watched_ms' => 1_800_000, 'decision' => ['direct_play', 'transcode'][$i % 2], 'client' => 'C'.($i % 7)];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            PlaySession::insert($chunk);
        }
        DB::enableQueryLog();
        $start = microtime(true);
        $s = app(MediaAnalytics::class)->summary(Period::of('90d'));
        $this->assertLessThan(40, count(DB::getQueryLog()));
        $this->assertLessThan(10, microtime(true) - $start);
        $this->assertSame(PlaySession::where('started_at', '>=', now()->subDays(90))->where('started_at', '<', now())->count(), $s['totals']['plays']);
        $this->assertCount(10, $s['titles']);
    }

    public function test_member_numbers(): void
    {
        $this->anna->forceFill(['access_expires_at' => now()->addDays(10), 'onboarding' => ['completed_at' => now()->toIso8601String()], 'created_at' => now()->subMonth()])->save();
        User::create(['name' => 'Old', 'email' => 'old@example.com', 'password' => 'Member-pass-1'])->forceFill(['access_expires_at' => now()->subDays(2), 'onboarding' => ['done' => []], 'created_at' => now()->subMonths(2)])->save();
        $this->play(['user_id' => $this->anna->id]);

        $t = app(MemberAnalytics::class)->summary(Period::of('7d'))['totals'];

        $this->assertSame([2, 1, 1, 0, 1, 1, 1, 50, 50], [$t['members'], $t['active'], $t['inactive'], $t['new'], $t['ended'], $t['endingSoon'], $t['watching'], $t['retention'], $t['onboarding']]);
    }

    public function test_request_numbers_including_processing_time_and_quota(): void
    {
        $this->anna->forceFill(['request_limit' => 4])->save();
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 1, 'title' => 'Dune', 'status' => 'available', 'arr_title_id' => 1, 'server_name' => 'Home', 'cost' => 1])
            ->forceFill(['created_at' => now()->subHours(10), 'ready_at' => now()->subHours(4)])->save();
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 2, 'title' => 'Dune', 'status' => 'queued', 'arr_title_id' => 2, 'server_name' => 'Home', 'cost' => 2]);
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'tv', 'tmdb_id' => 3, 'title' => 'Dark']);

        $s = app(RequestAnalytics::class)->summary(Period::of('7d'));

        $this->assertSame([3, 1, 1, 1, 6.0], [$s['totals']['requests'], $s['totals']['waiting'], $s['totals']['available'], $s['totals']['seerr'], $s['totals']['avgHours']]);
        $this->assertEquals(['Seerr' => 1, 'Home' => 2], $s['sources']);
        $this->assertSame(['Anna', 4, 4], [$s['quota'][0]['name'], $s['quota'][0]['limit'], $s['quota'][0]['used']]);
    }

    public function test_automation_numbers_link_to_workflows_and_runs(): void
    {
        $workflow = Workflow::create(['name' => 'Remind']);
        $version = $workflow->versions()->create(['number' => 1, 'graph' => ['nodes' => [], 'edges' => []]]);
        foreach ([['succeeded', 10], ['failed', 30], ['succeeded', 20]] as $i => [$status, $seconds]) {
            $run = WorkflowRun::create(['workflow_id' => $workflow->id, 'workflow_version_id' => $version->id, 'status' => $status, 'trigger' => 'manual', 'idempotency_key' => 'k'.$i]);
            $run->forceFill(['started_at' => now()->subMinutes(10), 'finished_at' => now()->subMinutes(10)->addSeconds($seconds)])->save();
            WorkflowRunStep::create(['workflow_run_id' => $run->id, 'node_id' => 'n0', 'type' => 'action.notify_member', 'status' => $status === 'failed' ? 'failed' : 'succeeded', 'attempt' => $status === 'failed' ? 3 : 1]);
        }

        $s = app(AutomationAnalytics::class)->summary(Period::of('7d'));

        $this->assertSame([3, 67, 33, 20.0, 2], [$s['totals']['runs'], $s['totals']['successRate'], $s['totals']['failureRate'], $s['totals']['avgSeconds'], $s['totals']['retries']]);
        $this->assertSame([['type' => 'action.notify_member', 'label' => 'Notify the member', 'failed' => 1]], $s['failedSteps']);
        $this->assertStringEndsWith('/admin/workflows/'.$workflow->id, $s['workflows'][0]['url']);
        $this->assertStringContainsString('/admin/workflows/runs/', $s['slowest'][0]['url']);
    }

    public function test_server_health_from_checks_and_no_invented_hardware_numbers(): void
    {
        foreach ([true, true, false, true] as $i => $up) {
            ServerCheck::create(['media_server_id' => $this->server->id, 'up' => $up, 'checked_at' => now()->subMinutes(5 * $i), 'response_ms' => 100 + $i * 10, 'error' => $up ? null : 'refused']);
        }
        $this->server->forceFill(['last_checked_at' => now()])->save();
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [$this->server->id => ['state' => 'ok', 'streams' => 1]], 'sessions' => [['serverId' => $this->server->id], ['serverId' => $this->server->id, 'stale' => true]]]);

        $s = app(ServerHealth::class)->overview()['servers'][0];

        $this->assertSame(['ok', '10.11.2', 100, 75.0, 1, 'refused'], [$s['status'], $s['version'], $s['responseMs'], $s['uptime']['24h'], $s['sessions'], $s['errors'][0]['error']]);
        foreach (['cpu', 'memory', 'gpu', 'disk'] as $absent) {
            $this->assertArrayNotHasKey($absent, $s);
        }
    }

    public function test_server_health_distinguishes_stale_failed_and_measured_zero_activity(): void
    {
        app(SiteSettings::class)->set(['analytics_interval' => '60']);
        $this->server->forceFill(['last_checked_at' => now()->subMinutes(20)])->save();
        $snapshot = ['at' => now()->toIso8601String(), 'servers' => [$this->server->id => ['state' => 'ok', 'streams' => 0]], 'sessions' => []];
        Cache::put(ActivityCollector::LIVE, $snapshot);
        $s = app(ServerHealth::class)->overview()['servers'][0];
        $this->assertSame('stale', $s['status']);
        $this->assertSame('ok', $s['collection']);
        $this->assertSame(0, $s['sessions']);

        $snapshot['servers'][$this->server->id] = ['state' => 'failed'];
        Cache::put(ActivityCollector::LIVE, $snapshot);
        $s = app(ServerHealth::class)->overview()['servers'][0];
        $this->assertSame('failed', $s['collection']);
        $this->assertNull($s['sessions']);

        $snapshot['servers'][$this->server->id] = ['state' => 'ok', 'streams' => 2];
        $snapshot['at'] = now()->subMinutes(4)->toIso8601String();
        Cache::put(ActivityCollector::LIVE, $snapshot);
        $s = app(ServerHealth::class)->overview()['servers'][0];
        $this->assertSame('stale', $s['collection']);
        $this->assertNull($s['sessions']);
        $this->assertNull(app(ServerHealth::class)->overview()['collectedAt']);

        $this->server->update(['is_enabled' => false]);
        $s = app(ServerHealth::class)->overview()['servers'][0];
        $this->assertSame('disabled', $s['collection']);
        $this->assertNull($s['sessions']);
        Http::assertNothingSent();
    }

    public function test_reports_export_safely_and_go_only_to_staff_who_asked_and_may_see_statistics(): void
    {
        $this->play(['title' => '=HYPERLINK("http://evil")']);
        $this->as($this->admin);
        $csv = $this->get('/admin/reports/export?range=7d&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('streaming,plays,1,0', $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $json = json_decode($this->get('/admin/reports/export?range=30d&format=json')->assertOk()->streamedContent(), true);
        $this->assertSame(30, $json['period']['days']);

        Notification::fake();
        $support = $this->staff(AdminRole::SUPPORT, 'sup@example.com');
        app(SiteSettings::class)->set(['report_schedule' => 'daily', 'mail_enabled' => '1', 'report_recipients' => implode(',', [$this->admin->id, $support->id, $this->anna->id])]);
        Artisan::call('clubarr:send-report');
        Notification::assertSentTo($this->admin, AnalyticsReportMail::class);
        Notification::assertNotSentTo([$support, $this->anna], AnalyticsReportMail::class);

        $this->post('/admin/reports/subscribe', ['on' => false]);
        $this->assertFalse(Reports::recipients()->contains('id', $this->admin->id));
    }

    public function test_alerts_are_acknowledged_and_rules_saved(): void
    {
        $alert = Alert::create(['rule' => 'server_offline', 'fingerprint' => 'server_offline:server:1', 'severity' => 'critical', 'status' => 'open', 'title' => 'Home does not answer', 'opened_at' => now(), 'last_seen_at' => now()]);
        $this->as($this->admin);
        $this->studio('/admin/alert-center', 'AdminAlertCenter')->assertJsonPath('props.alerts.data.0.title', 'Home does not answer')->assertJsonPath('props.counts.critical', 1);

        $this->post('/admin/alert-center/'.$alert->id.'/acknowledge');
        $this->assertSame(['acknowledged', $this->admin->id], [$alert->fresh()->status, $alert->fresh()->acknowledged_by]);

        $rules = collect(Monitor::rules())->map(fn ($r) => $r)->all();
        $rules['many_streams'] = ['enabled' => true, 'threshold' => 3, 'severity' => 'critical', 'cooldown' => 5];
        $this->post('/admin/alert-center/rules', ['rules' => $rules, 'minSeverity' => 'critical'])->assertSessionHasNoErrors();
        $this->assertSame(3, Monitor::rules()['many_streams']['threshold']);
    }

    public function test_history_is_private_and_can_be_forgotten(): void
    {
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $this->play(['user_id' => $this->anna->id, 'title' => 'Annas film']);
        $this->play(['user_id' => $bob->id, 'title' => 'Bobs film']);
        $this->anna->serverAccounts()->create(['media_server_id' => $this->server->id, 'remote_id' => 'a', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);

        $this->as($this->anna);
        $stored = $this->studio('/my-stats', 'MemberStats', 'stored')->json('props.stored');
        $this->assertSame(['Annas film'], array_column($stored['recent'], 'title'));

        $this->post('/profile/history/forget')->assertRedirect();
        $this->assertSame(['Bobs film'], PlaySession::pluck('title')->all());

        $this->as($this->admin)->post('/admin/analytics/members/'.$bob->id.'/forget');
        $this->assertSame(0, PlaySession::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.history_forgotten', 'subject_id' => $bob->id]);
    }

    public function test_live_snapshot_distinguishes_unavailable_servers_and_does_not_expose_raw_errors(): void
    {
        $silo = MediaServer::create(['name' => 'Silo', 'type' => ServerType::Silo, 'url' => 'http://silo.local', 'api_key' => 'private-token', 'is_enabled' => true]);
        $disabled = MediaServer::create(['name' => 'Disabled', 'type' => ServerType::Plex, 'url' => 'http://plex.local', 'api_key' => 'private-token', 'is_enabled' => false]);
        Cache::put(ActivityCollector::LIVE, [
            'at' => now()->toIso8601String(),
            'servers' => [
                $this->server->id => ['state' => 'ok', 'streams' => 0, 'error' => 'secret-diagnostic'],
                $disabled->id => ['state' => 'ok', 'streams' => 4],
            ],
            'sessions' => [],
        ]);
        $this->as($this->admin);
        $response = $this->getJson('/admin/analytics/live/data')->assertOk()->assertHeader('Cache-Control')->assertDontSee('secret-diagnostic')->assertDontSee('private-token');
        $servers = collect($response->json('servers'))->keyBy('id');
        $this->assertSame('ok', $servers[$this->server->id]['state']);
        $this->assertSame(0, $servers[$this->server->id]['streams']);
        $this->assertSame('unknown', $servers[$silo->id]['state']); // No live capability observation yet.
        $this->assertNull($servers[$silo->id]['streams']);
        $this->assertSame('disabled', $servers[$disabled->id]['state']);
        $this->assertNull($servers[$disabled->id]['streams']);
        $this->studio('/admin/analytics/live?server='.$silo->id, 'AdminLiveActivity')->assertJsonPath('props.initialServer', (string) $silo->id);

        $this->travel(15)->minutes();
        $servers = collect($this->getJson('/admin/analytics/live/data')->assertOk()->json('servers'))->keyBy('id');
        $this->assertSame('stale', $servers[$this->server->id]['state']);
        $this->assertNull($servers[$this->server->id]['streams']);
        Http::assertNothingSent();
    }

    public function test_the_live_page_reads_only_the_collected_picture_and_posters_are_raster_only(): void
    {
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [], 'sessions' => [[
            'serverId' => $this->server->id, 'server' => 'Home', 'serverType' => 'jellyfin', 'memberId' => $this->anna->id, 'key' => 's1:ep', 'username' => 'anna', 'title' => 'Dark',
            'episode' => null, 'type' => 'episode', 'state' => 'playing', 'positionMs' => 1, 'durationMs' => 2, 'client' => 'Web', 'device' => 'Firefox', 'platform' => null, 'videoCodec' => 'h264',
            'audioCodec' => 'aac', 'height' => 1080, 'bitrateKbps' => 8000, 'bandwidthKbps' => null, 'decision' => 'transcode', 'transcodeReason' => 'x', 'hardware' => true, 'library' => null, 'posterRef' => 'abc'],
        ]]);
        $this->as($this->admin)->getJson('/admin/analytics/live/data')->assertOk()->assertJsonPath('sessions.0.member', 'Anna')->assertJsonPath('sessions.0.decision', 'transcode');
        Http::assertNothingSent();

        Http::fake(['jf.local/Items/abc/Images/Primary*' => Http::response('<svg onload="x"/>', 200, ['Content-Type' => 'image/svg+xml']),
            'jf.local/Items/ok/Images/Primary*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg'])]);
        $this->get('/admin/analytics/poster/'.$this->server->id.'?ref=abc')->assertNotFound();
        $this->get('/admin/analytics/poster/'.$this->server->id.'?ref=ok')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }
}
