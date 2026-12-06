<?php

namespace Tests\Feature\ControlCenter;

use App\Enums\AccountStatus;
use App\Http\Controllers\AdminAuditController;
use App\Models\AccessRequest;
use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The dashboard, the System Health Center, the global search and the audit log's filters and export. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Head Admin', 'email' => 'head@example.com']);
    }

    private function member(string $name, ?string $ends = null): User
    {
        $server = MediaServer::firstOrCreate(['name' => 'Cinema'], ['type' => 'jellyfin', 'url' => 'http://cinema.test', 'api_key' => 'secret-key-1']);
        // A fixed email: the admin search matches email too, and a random one could contain the search word.
        $user = User::factory()->create(['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@example.com', 'access_expires_at' => $ends]);
        $user->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active, 'remote_id' => $name]);

        return $user;
    }

    public function test_the_dashboard_counts_from_the_database(): void
    {
        $this->member('Active');
        $this->member('Ending', now()->addDays(3)->toDateTimeString());
        $this->member('Ended', now()->subDay()->toDateTimeString());
        AccessRequest::forceCreate(['name' => 'Applicant', 'email' => 'applicant@example.com', 'status' => 'pending']);
        DB::table('failed_jobs')->insert(['uuid' => '22222222-2222-2222-2222-222222222222', 'connection' => 'database', 'queue' => 'default',
            'payload' => '{"displayName":"App\\\\Jobs\\\\SendPush","data":{"commandName":"App\\\\Jobs\\\\SendPush"}}', 'exception' => 'Error: x', 'failed_at' => now()]);
        $this->actingAs($this->admin);

        $page = $this->studio('/admin', 'AdminHome', 'memberships,admissions,requests,growth,backups');
        $page->assertJsonPath('props.memberships.active', 2)->assertJsonPath('props.memberships.expired', 1)
            ->assertJsonPath('props.memberships.expiring7', 1)->assertJsonPath('props.memberships.upcoming.0.name', 'Ending')
            ->assertJsonPath('props.admissions.waitlist.applications', 1);
        $this->assertCount(12, $page->json('props.growth.weeks'));
        $this->assertSame(3, collect($page->json('props.growth.weeks'))->sum('value'));

        $health = $this->studio('/admin', 'AdminHome', 'attention,health,servers,jobs');
        $titles = collect($health->json('props.attention'))->pluck('title');
        $this->assertContains('1 job failed in the last 24 hours', $titles);
        $this->assertContains('1 application waits', $titles);
        $levels = collect($health->json('props.attention'))->pluck('level')->all();
        $this->assertSame($levels, collect($levels)->sortBy(fn ($l) => ['critical' => 0, 'warning' => 1, 'task' => 2, 'info' => 3][$l])->values()->all());
        $health->assertJsonPath('props.servers.0.name', 'Cinema')->assertJsonPath('props.servers.0.members', 3)->assertDontSee('secret-key-1');
    }

    public function test_a_moderator_sees_only_their_parts(): void
    {
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::MODERATOR]);
        $this->actingAs($moderator);
        $page = $this->studio('/admin', 'AdminHome')->assertJsonPath('props.servers', null)->assertJsonPath('props.health', null)->assertJsonPath('props.jobs', null);
        $this->assertNotContains('System health', collect($page->json('props.quickActions'))->pluck('label'));
        $this->studio('/admin', 'AdminHome', 'attention')->assertJsonMissingPath('props.attention.0.url');
    }

    public function test_system_health_center_shows_the_snapshot(): void
    {
        $this->actingAs($this->admin);
        $page = $this->studio('/admin/system', 'AdminSystemHealth', 'snapshot');
        $page->assertJsonPath('props.snapshot.schema', 1);
        foreach (['database', 'queue', 'scheduler', 'media_servers', 'integrations', 'backups', 'disk'] as $part) {
            $this->assertArrayHasKey($part, $page->json('props.snapshot.components'));
        }
        $this->assertArrayHasKey('available', $page->json('props.snapshot.update'));
        app(SiteSettings::class)->set(['internal_latest_version' => '99.0.0', 'internal_latest_url' => 'https://github.com/x/y/releases/tag/v99.0.0']);
        $this->getJson('/admin/system/health')->assertOk()->assertJsonPath('update.available', true)->assertJsonPath('update.latest', '99.0.0');
    }

    public function test_search_finds_only_what_the_admin_may_open(): void
    {
        $this->member('Anna Jensen');
        $other = User::factory()->create(['is_admin' => true, 'name' => 'Anna Admin', 'email' => 'second-admin@example.com']);
        $this->actingAs($this->admin);
        $results = $this->getJson('/admin/search?q=anna')->assertOk()->json('results');
        $this->assertEqualsCanonicalizing(['Anna Jensen', 'Anna Admin'], array_column($results, 'label'));
        $this->getJson('/admin/search?q=a')->assertJsonCount(0, 'results');
        $this->getJson('/admin/search?q=cine')->assertJsonPath('results.0.type', 'server');

        $support = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::SUPPORT, 'email' => 'support@example.com']);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($support);
        $results = $this->getJson('/admin/search?q=anna')->json('results');
        $this->assertSame(['Anna Jensen'], array_column($results, 'label'));
        $this->assertSame([], $this->getJson('/admin/search?q=cine')->json('results'));
        $this->assertNotNull($other);
    }

    public function test_the_audit_log_filters_and_exports_safely(): void
    {
        $this->actingAs($this->admin);
        Audit::log('member.updated', null, ['name' => '=cmd|calc']);
        Audit::log('backup.made');
        AuditLog::query()->where('action', 'backup.made')->update(['created_at' => now()->subDays(10)]);

        $this->studio('/admin/audit-logs?area=member', 'AdminAudit')->assertJsonPath('props.total', 1)->assertJsonPath('props.entries.data.0.action', 'member.updated');
        $this->studio('/admin/audit-logs?from='.now()->subDays(11)->toDateString().'&to='.now()->subDays(9)->toDateString(), 'AdminAudit')
            ->assertJsonPath('props.total', 1)->assertJsonPath('props.entries.data.0.action', 'backup.made');
        $this->studio('/admin/audit-logs?actor='.$this->admin->id.'&q=calc', 'AdminAudit')->assertJsonPath('props.total', 1);
        $this->studio('/admin/audit-logs?q=CALC', 'AdminAudit')->assertJsonPath('props.total', 1); // case does not matter, on any database
        $this->studio('/admin/audit-logs?from=not-a-date', 'AdminAudit')->assertJsonPath('props.from', null);

        $csv = $this->get('/admin/audit-logs/export?area=member')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
        $this->assertStringContainsString('member.updated', $csv);
        $this->assertStringNotContainsString('backup.made', $csv);
        $this->assertStringContainsString('name: =cmd|calc', $csv); // inside the cell, not at its start
        $this->assertStringNotContainsString("\n=", $csv);
        $this->assertTrue(AuditLog::where('action', 'audit.exported')->exists());
        $this->assertSame("'=x", AdminAuditController::cell('=x'));
        $this->assertSame("'@x", AdminAuditController::cell('@x'));
    }
}
