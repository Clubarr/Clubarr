<?php

namespace Tests\Feature\Health;

use App\Analytics\ServerHealth;
use App\Enums\ServerType;
use App\Jobs\QueueNames;
use App\MediaServers\ServerHttp;
use App\Models\ApiKey;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\Checks;
use App\Services\Health\Heartbeats;
use App\Services\Health\IntegrationHealth;
use App\Services\Health\SystemHealth;
use App\Services\SiteSettings;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** One health snapshot for the database, queue, scheduler, servers, integrations and backups. */
class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'cache.default' => 'database']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
    }

    private function everythingRuns(): void
    {
        foreach (SystemHealth::WORKERS as $queues) {
            event(new Looping('database', $queues));
        }
        event(new ScheduledTaskStarting(new ScheduledEvent(app(CacheEventMutex::class), 'clubarr:check-requests')));
    }

    public function test_the_snapshot_has_every_part_and_is_ok_when_everything_runs(): void
    {
        $this->everythingRuns();
        $snapshot = app(SystemHealth::class)->snapshot();

        $this->assertSame(SystemHealth::SCHEMA, $snapshot['schema']);
        $this->assertSame(['database', 'queue', 'scheduler', 'media_servers', 'integrations', 'backups', 'disk'], array_keys($snapshot['components']));
        foreach ($snapshot['components'] as $name => $part) {
            $this->assertContains($part['status'], ['ok', 'warn', 'fail', 'off'], $name);
        }
        $this->assertSame('ok', $snapshot['components']['queue']['status']);
        $this->assertSame('ok', $snapshot['components']['scheduler']['status']);
        $this->assertSame([QueueNames::CRITICAL => 0, QueueNames::DEFAULT => 0, QueueNames::BULK => 0], $snapshot['components']['queue']['pending']);
        $this->assertNotSame('fail', $snapshot['status']);
    }

    public function test_scheduler_initializes_only_during_the_first_two_minutes_and_checks_agree(): void
    {
        app(SiteSettings::class)->set(['internal_setup_completed_at' => (string) now()->getTimestamp()]);
        $health = app(SystemHealth::class);
        $this->assertSame('off', $health->snapshot()['components']['scheduler']['status']);
        $this->assertTrue($health->snapshot()['components']['scheduler']['initializing']);
        $this->assertNotContains('The scheduler does not seem to run', array_column(app(Checks::class)->all(), 'title'));

        $this->travel(120)->seconds();
        $this->assertSame('fail', $health->snapshot()['components']['scheduler']['status']);
        $this->assertContains('The scheduler does not seem to run', array_column(app(Checks::class)->all(), 'title'));

        Heartbeats::mark('scheduler');
        $this->assertSame('ok', $health->snapshot()['components']['scheduler']['status']);
        $this->assertContains('The scheduler runs', array_column(app(Checks::class)->all(), 'title'));
        $this->assertNotContains('The scheduler does not seem to run', array_column(app(Checks::class)->all(), 'title'));
    }

    public function test_delayed_jobs_are_not_counted_as_waiting(): void
    {
        $this->everythingRuns();
        $now = now()->getTimestamp();
        DB::table('jobs')->insert([
            ['queue' => QueueNames::DEFAULT, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now - 30, 'created_at' => $now - 30],
            ['queue' => QueueNames::DEFAULT, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now + 3600, 'created_at' => $now],
        ]);
        $queue = app(SystemHealth::class)->snapshot()['components']['queue'];
        $this->assertSame(1, $queue['pending'][QueueNames::DEFAULT]);
        $this->assertSame(1, $queue['delayed'][QueueNames::DEFAULT]);
    }

    public function test_a_stopped_worker_or_scheduler_fails_and_failed_jobs_warn(): void
    {
        event(new Looping('database', QueueNames::CRITICAL.','.QueueNames::DEFAULT)); // the bulk worker never beats
        $snapshot = app(SystemHealth::class)->snapshot();
        $this->assertSame('fail', $snapshot['components']['queue']['status']);
        $this->assertSame('fail', $snapshot['components']['scheduler']['status']);
        $this->assertSame('fail', $snapshot['status']);

        $this->everythingRuns();
        DB::table('failed_jobs')->insert(['uuid' => 'u-1', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        $queue = app(SystemHealth::class)->snapshot()['components']['queue'];
        $this->assertSame('warn', $queue['status']);
        $this->assertSame(1, $queue['failed_last_24h']);

        $this->travel(SystemHealth::STALE + 1)->seconds();
        $this->assertSame('fail', app(SystemHealth::class)->snapshot()['components']['scheduler']['status']);
    }

    public function test_outside_services_are_followed_through_every_call_and_never_hold_secrets(): void
    {
        $this->everythingRuns();
        Http::fake(['seerr.lan/*' => Http::sequence()->push(['ok' => true])->push('', 503)->push('', 503)->push('', 503)->push(['ok' => true])]);
        $seerr = new ServerHttp('http://seerr.lan/api/v1', ['X-Api-Key' => 'the-secret-key'], 'Seerr');

        $seerr->json('GET', '/status');
        $this->assertSame('ok', app(SystemHealth::class)->snapshot()['components']['integrations']['status']);

        try {
            $seerr->json('GET', '/status');
        } catch (\Throwable) {
        }
        $snapshot = app(SystemHealth::class)->snapshot();
        $service = $snapshot['components']['integrations']['services'][0];
        $this->assertSame(['Seerr', 'seerr.lan', 'fail', 503], [$service['name'], $service['host'], $service['status'], $service['last_status']]);
        $this->assertSame('warn', $snapshot['status'], 'an outside service down is a warning, Clubarr still runs');
        $this->assertStringNotContainsString('the-secret-key', (string) json_encode($snapshot));

        $seerr->json('GET', '/status');
        $this->assertSame('ok', app(SystemHealth::class)->snapshot()['components']['integrations']['services'][0]['status']);
    }

    public function test_replacing_a_media_server_address_removes_its_old_health_entry(): void
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://old.local', 'api_key' => 'k']);
        IntegrationHealth::record('Home', 'http://old.local', false);
        $server->update(['url' => 'http://new.local']);
        IntegrationHealth::record('Home', 'http://new.local', true);

        $rows = IntegrationHealth::all();
        $this->assertSame(['new.local'], array_column($rows, 'host'));

        $server->delete();
        $this->assertSame([], IntegrationHealth::all());
    }

    public function test_admin_can_forget_one_obsolete_integration_without_affecting_other_services(): void
    {
        IntegrationHealth::record('Plex', 'http://old.local', false);
        IntegrationHealth::record('Plex', 'http://new.local', true);
        $url = '/admin/system/integrations/forget';
        $data = ['name' => 'Plex', 'host' => 'old.local'];
        $this->actingAs($this->admin)->post($url, $data)->assertSessionHasErrors('confirm');
        $this->assertCount(2, IntegrationHealth::all());
        $this->post($url, $data + ['confirm' => true])->assertRedirect('/admin/system');
        $this->assertSame(['new.local'], array_column(IntegrationHealth::all(), 'host'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'integration.health_forgotten']);
        IntegrationHealth::record('Plex', 'http://old.local', false);
        $this->assertCount(2, IntegrationHealth::all());
    }

    public function test_admin_forgets_only_the_selected_port(): void
    {
        IntegrationHealth::record('Radarr', 'http://arr.test:7878', false, 503);
        IntegrationHealth::record('Radarr', 'http://arr.test:7879', true);
        $url = '/admin/system/integrations/forget';
        $data = ['name' => 'Radarr', 'host' => 'arr.test', 'confirm' => true];
        $this->actingAs($this->admin)->post($url, $data)->assertRedirect();
        $this->assertCount(2, IntegrationHealth::all());
        $this->post($url, $data + ['endpoint' => 'http://arr.test:7878'])->assertRedirect();
        $this->assertSame(['http://arr.test:7879'], array_column(IntegrationHealth::all(), 'endpoint'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'integration.health_forgotten']);
    }

    public function test_status_history_can_be_cleared_without_deleting_audit_events(): void
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        Audit::log('server.down', $server);
        $this->assertCount(1, app(ServerHealth::class)->overview()['changes']);
        $this->actingAs($this->admin)->post('/admin/analytics/servers/clear-changes', ['confirm' => true])->assertRedirect();
        $this->assertSame([], app(ServerHealth::class)->overview()['changes']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'server.down', 'subject_id' => $server->id]);
        Audit::log('server.up', $server);
        $this->assertCount(1, app(ServerHealth::class)->overview()['changes']);
        $this->assertTrue(app(ServerHealth::class)->overview()['changes'][0]['up']);
    }

    public function test_members_cannot_clear_health_records(): void
    {
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->actingAs($member)->post('/admin/system/integrations/forget', ['name' => 'Plex', 'host' => 'old.local', 'confirm' => true])->assertForbidden();
        $this->post('/admin/analytics/servers/clear-changes', ['confirm' => true])->assertForbidden();
    }

    public function test_a_media_server_shows_its_check_and_last_sync(): void
    {
        $this->everythingRuns();
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $server->forceFill(['last_checked_at' => now(), 'last_error' => 'Could not reach Home at http://jf.local.'])->save();
        Heartbeats::mark('sync:'.$server->id);

        $servers = app(SystemHealth::class)->snapshot()['components']['media_servers'];
        $this->assertSame('fail', $servers['status']);
        $this->assertSame('Home', $servers['servers'][0]['name']);
        $this->assertNotNull($servers['servers'][0]['last_synced_at']);
        $this->assertStringContainsString('Could not reach', $servers['servers'][0]['last_error']);
    }

    public function test_full_admins_read_it_moderators_and_members_do_not_and_the_api_gives_a_summary(): void
    {
        $this->everythingRuns();
        $this->actingAs($this->admin)->getJson('/admin/system/health')->assertOk()->assertJsonPath('schema', 1)->assertJsonStructure(['status', 'components' => ['database', 'queue']]);

        $moderator = new User(['name' => 'Mod', 'email' => 'mod@example.com', 'password' => 'Admin-pass-1234']);
        $moderator->forceFill(['is_admin' => true, 'admin_role' => 'moderator'])->save();
        $this->flushSession();
        $this->actingAs($moderator)->getJson('/admin/system/health')->assertForbidden();
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->flushSession();
        $this->actingAs($member)->getJson('/admin/system/health')->assertForbidden();

        [, $token] = ApiKey::issue('Monitor', false, $this->admin);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/health', ['Authorization' => 'Bearer '.$token])->assertOk()
            ->assertJsonPath('components.queue', 'ok')->assertJsonMissingPath('components.queue.workers');

        $this->travel(SystemHealth::STALE + 1)->seconds();
        $this->getJson('/api/v1/health', ['Authorization' => 'Bearer '.$token])->assertStatus(503)->assertJsonPath('status', 'fail');
    }
}
