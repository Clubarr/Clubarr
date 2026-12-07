<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityCollector;
use App\Analytics\Monitor;
use App\Enums\ServerType;
use App\Jobs\SendAdminAlert;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitorTest extends TestCase
{
    use RefreshDatabase;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
    }

    private function tick(): array
    {
        return app(Monitor::class)->run(now());
    }

    private function down(int $minutesAgo): void
    {
        ServerCheck::create(['media_server_id' => $this->server->id, 'up' => false, 'checked_at' => now()->subMinutes($minutesAgo), 'error' => 'refused']);
    }

    public function test_an_offline_server_opens_one_alert_counts_it_resolves_it_and_waits_out_the_cooldown(): void
    {
        $this->server->forceFill(['last_error' => 'Connection refused'])->save();
        $this->down(12);
        $this->down(6);

        $this->assertSame(1, $this->tick()['opened']);
        $this->assertSame(0, $this->tick()['opened']);
        $alert = Alert::sole();
        $this->assertSame(['open', 'critical', 2, 'Home does not answer'], [$alert->status, $alert->severity, $alert->count, $alert->title]);
        $this->assertSame(1, AuditLog::query()->where('action', 'alert.opened')->count());

        $this->server->forceFill(['last_error' => null])->save();
        ServerCheck::create(['media_server_id' => $this->server->id, 'up' => true, 'checked_at' => now()]);
        $this->assertSame(1, $this->tick()['resolved']);
        $this->assertSame('resolved', $alert->fresh()->status);

        $this->travel(5)->minutes();
        $this->server->forceFill(['last_error' => 'again'])->save();
        $this->down(15);
        $this->tick();
        $this->assertSame(1, Alert::count(), 'flapping inside the cooldown is not a new alert');
        $this->travel(31)->minutes();
        $this->tick();
        $this->assertSame(2, Alert::count());
    }

    public function test_slow_answers_many_transcodes_and_failed_workflows(): void
    {
        foreach ([3500, 4200, 3900] as $i => $ms) {
            ServerCheck::create(['media_server_id' => $this->server->id, 'up' => true, 'checked_at' => now()->subMinutes(5 * $i), 'response_ms' => $ms]);
        }
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [], 'sessions' => array_fill(0, 7, ['decision' => 'transcode', 'serverId' => $this->server->id])]);

        $this->tick();

        $this->assertEqualsCanonicalizing(['slow_response', 'many_transcodes'], Alert::pluck('rule')->all());
        $this->assertStringContainsString('3866 ms', Alert::where('rule', 'slow_response')->value('detail'));
    }

    public function test_a_rule_can_be_turned_off_and_its_threshold_changed(): void
    {
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [], 'sessions' => array_fill(0, 7, ['decision' => 'transcode'])]);
        app(SiteSettings::class)->set(['alert_rules' => json_encode(['many_transcodes' => ['enabled' => false], 'many_streams' => ['threshold' => 5, 'severity' => 'critical']])]);

        $this->tick();

        $this->assertSame([['many_streams', 'critical']], Alert::query()->get(['rule', 'severity'])->map(fn ($a) => [$a->rule, $a->severity])->all());
    }

    public function test_stale_live_data_makes_no_claim_about_streams(): void
    {
        Cache::put(ActivityCollector::LIVE, ['at' => now()->subHour()->toIso8601String(), 'servers' => [], 'sessions' => array_fill(0, 30, ['decision' => 'transcode'])]);
        $this->tick();
        $this->assertSame(0, Alert::count());
    }

    public function test_alerts_reach_the_admin_channels_from_the_minimum_severity(): void
    {
        Bus::fake([SendAdminAlert::class]);
        app(SiteSettings::class)->set(['alerts_ntfy_url' => 'https://ntfy.example/club', 'alerts_min_severity' => 'warning', 'site_name' => 'Kino']);
        Cache::put(ActivityCollector::LIVE, ['at' => now()->toIso8601String(), 'servers' => [], 'sessions' => array_fill(0, 25, ['decision' => 'direct_play'])]);

        $this->tick();
        Bus::assertNotDispatched(SendAdminAlert::class); // "many streams" is info

        $this->server->forceFill(['last_error' => 'Connection refused'])->save();
        $this->down(20);
        $this->tick();
        Bus::assertDispatched(SendAdminAlert::class, fn (SendAdminAlert $job) => str_contains($job->text, '[CRITICAL] Home does not answer'));
    }

    public function test_checks_record_how_long_the_server_took_and_why_it_failed(): void
    {
        Http::fake(['jf.local/*' => Http::response('down', 500)]);
        $this->server->forceFill(['is_enabled' => true])->save();

        Artisan::call('clubarr:check-servers');

        $check = ServerCheck::sole();
        $this->assertFalse($check->up);
        $this->assertNotNull($check->response_ms);
        $this->assertNotEmpty($check->error);
    }
}
