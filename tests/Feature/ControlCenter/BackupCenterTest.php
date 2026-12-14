<?php

namespace Tests\Feature\ControlCenter;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Backups;
use App\Services\Checks;
use App\Services\Health\SystemHealth;
use App\Services\SiteSettings;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The Backup Center: schedule, second folder, verifying and previewing without restoring. */
class BackupCenterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/clubarr-center-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        touch($this->dir.'/clubarr.sqlite');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->dir.'/clubarr.sqlite', 'clubarr.backup_path' => $this->dir.'/backups']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_scheduled_backups_are_opt_in_by_default(): void
    {
        $settings = app(SiteSettings::class);
        $this->assertSame('off', $settings->get('backup_schedule'));
        $this->assertSame('off', app(SystemHealth::class)->backups()['status']);
        $this->assertContains('Scheduled backups are off', array_column(app(Checks::class)->all(), 'title'));
        Carbon::setTestNow('2027-01-10 03:45:00');
        $this->assertFalse(Backups::due());
        $this->artisan('clubarr:backup', ['--scheduled' => true])->assertSuccessful();
        $this->assertSame([], Backups::list());

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->studio('/admin/backups', 'AdminBackups')->assertJsonPath('props.schedule.frequency', 'off')->assertJsonPath('props.next', null);
        $this->post('/admin/backups/schedule', ['frequency' => 'daily', 'time' => '03:41', 'keep' => 7])->assertRedirect('/admin/backups');
        $settings->refresh();
        $this->assertSame('daily', $settings->get('backup_schedule'));
    }

    public function test_the_schedule_decides_when_a_backup_is_due(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(['backup_schedule' => 'daily']);
        Carbon::setTestNow('2027-01-10 03:30:00');
        $this->assertFalse(Backups::due());
        Carbon::setTestNow('2027-01-10 03:45:00');
        $this->assertTrue(Backups::due());
        $this->artisan('clubarr:backup', ['--scheduled' => true])->assertSuccessful();
        $this->assertCount(1, Backups::list());
        $this->assertFalse(Backups::due());
        $this->artisan('clubarr:backup', ['--scheduled' => true])->assertSuccessful();
        $this->assertCount(1, Backups::list());

        $settings->set(['backup_schedule' => '6h']);
        Carbon::setTestNow('2027-01-10 09:00:00');
        $this->assertFalse(Backups::due());
        Carbon::setTestNow('2027-01-10 09:41:00');
        $this->assertTrue(Backups::due());

        $settings->set(['backup_schedule' => 'off']);
        $this->assertFalse(Backups::due());

        $settings->set(['backup_schedule' => 'weekly']);
        Carbon::setTestNow('2027-01-12 04:00:00');
        $this->assertFalse(Backups::due());
        Carbon::setTestNow('2027-01-17 04:00:00');
        $this->assertTrue(Backups::due());
    }

    public function test_a_new_installation_an_update_or_a_restart_never_backs_up_at_once(): void
    {
        // With daily backups explicitly enabled, wait for the next nightly slot.
        app(SiteSettings::class)->set(['backup_schedule' => 'daily']);
        Carbon::setTestNow('2027-01-10 15:00:00');
        $this->artisan('clubarr:backup', ['--scheduled' => true])->assertSuccessful();
        Carbon::setTestNow('2027-01-10 15:10:00');
        $this->artisan('clubarr:backup', ['--scheduled' => true])->assertSuccessful();
        $this->assertSame([], Backups::list());
        Carbon::setTestNow('2027-01-11 03:50:00');
        $this->assertTrue(Backups::due());

        // An update: only the copy before migrating exists, and it does not count as a scheduled one.
        app(SiteSettings::class)->set(['internal_backup_since' => '']);
        File::ensureDirectoryExists($this->dir.'/backups');
        touch($this->dir.'/backups/clubarr-before-update-0.30.0-beta-2027-01-11-155000.sqlite');
        Carbon::setTestNow('2027-01-11 15:55:00');
        $this->assertFalse(Backups::due(), 'started after the nightly time: waits for tomorrow');

        // After an update from a version with the old nightly job, its newest copy is where the schedule counts from.
        app(SiteSettings::class)->set(['internal_backup_since' => '', 'backup_schedule' => '6h']);
        touch($this->dir.'/backups/clubarr-2027-01-11-120000.sqlite', Carbon::parse('2027-01-11 12:00:00')->getTimestamp());
        $this->assertFalse(Backups::due());
        Carbon::setTestNow('2027-01-11 17:56:00');
        $this->assertTrue(Backups::due());
    }

    public function test_first_backup_is_pending_until_the_first_due_slot_has_passed(): void
    {
        Carbon::setTestNow('2027-01-10 15:00:00');
        app(SiteSettings::class)->set(['backup_schedule' => 'daily', 'internal_setup_completed_at' => (string) now()->getTimestamp()]);
        $health = app(SystemHealth::class);
        $this->assertTrue($health->snapshot()['components']['backups']['awaiting_first']);
        $this->assertSame('off', $health->snapshot()['components']['backups']['status']);
        $this->assertNotContains('No backup in the last two days', array_column(app(Checks::class)->all(), 'title'));

        Carbon::setTestNow('2027-01-11 04:00:00');
        $this->assertSame('warn', $health->snapshot()['components']['backups']['status']);
        $this->assertContains('No backup yet', array_column(app(Checks::class)->all(), 'title'));

        Carbon::setTestNow('2027-01-12 02:00:00');
        $this->assertSame('warn', $health->snapshot()['components']['backups']['status']);

        app(SiteSettings::class)->set(['backup_schedule' => 'off']);
        $this->assertFalse($health->snapshot()['components']['backups']['awaiting_first']);
    }

    public function test_admins_set_the_schedule_and_a_second_folder_that_gets_copies(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $mirror = $this->dir.'/share';
        mkdir($mirror);

        $this->post('/admin/backups/schedule', ['frequency' => '12h', 'time' => '02:00', 'keep' => 2, 'mirror' => '/does/not/exist'])->assertSessionHasErrors('mirror');
        $this->post('/admin/backups/schedule', ['frequency' => '12h', 'time' => '02:00', 'keep' => 2, 'mirror' => public_path()])->assertSessionHasErrors('mirror');
        $this->post('/admin/backups/schedule', ['frequency' => '12h', 'time' => '02:00', 'keep' => 2, 'mirror' => $this->dir.'/backups'])->assertSessionHasErrors('mirror');
        $this->post('/admin/backups/schedule', ['frequency' => 'hourly', 'time' => '02:00', 'keep' => 2])->assertSessionHasErrors('frequency');
        $this->post('/admin/backups/schedule', ['frequency' => '12h', 'time' => '02:00', 'keep' => 2, 'mirror' => $mirror])->assertRedirect('/admin/backups');
        $this->assertTrue(AuditLog::where('action', 'backup.schedule_changed')->exists());

        $backups = app(Backups::class);
        foreach (['2027-01-01 10:00:00', '2027-01-01 23:00:00', '2027-01-02 12:00:00'] as $at) {
            Carbon::setTestNow($at);
            $backups->automatic();
        }
        $this->assertCount(2, Backups::list());
        $this->assertCount(2, glob($mirror.'/clubarr-*.sqlite'));
        $this->assertSame('ok', Backups::last()['mirror']);

        $page = $this->studio('/admin/backups', 'AdminBackups');
        $page->assertJsonPath('props.schedule.frequency', '12h')->assertJsonPath('props.schedule.keep', 2)->assertJsonCount(2, 'props.backups')
            ->assertJsonPath('props.backups.0.kind', 'automatic');
        $this->assertNotNull($page->json('props.next'));
    }

    public function test_a_backup_is_verified_and_previewed_without_restoring(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->count(2)->create();
        $this->actingAs($admin);
        $name = app(Backups::class)->automatic();
        User::factory()->create();

        $this->postJson('/admin/backups/verify', ['backup' => $name])->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('integrity', 'ok')->assertJsonPath('counts.members', 2)->assertJsonPath('pending_migrations', 0);
        $this->postJson('/admin/backups/verify', ['backup' => '../../etc/passwd'])->assertStatus(422);

        $preview = $this->postJson('/admin/backups/preview', ['source' => 'automatic', 'backup' => $name])->assertOk()->json();
        $members = collect($preview['compare'])->firstWhere('label', 'Members');
        $this->assertSame(['now' => 3, 'backup' => 2], ['now' => $members['now'], 'backup' => $members['backup']]);
        $this->assertSame(4, User::count()); // nothing restored

        // A damaged file is reported, not used.
        file_put_contents($this->dir.'/backups/clubarr-broken.sqlite', "SQLite format 3\0".str_repeat('x', 2000));
        $this->postJson('/admin/backups/verify', ['backup' => 'clubarr-broken.sqlite'])->assertOk()->assertJsonPath('ok', false);

        // A downloaded file is read with its password, compared, and thrown away.
        $file = app(Backups::class)->export('a long password');
        $upload = UploadedFile::fake()->createWithContent('club.clubarr', $file);
        $this->post('/admin/backups/preview', ['source' => 'file', 'file' => $upload, 'password' => 'wrong password'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', 'Wrong password, or the file is damaged.');
        $upload = UploadedFile::fake()->createWithContent('club.clubarr', $file);
        $this->post('/admin/backups/preview', ['source' => 'file', 'file' => $upload, 'password' => 'a long password'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('other_installation', false);
        $this->assertSame([], glob($this->dir.'/backups/preview-*') ?: []);
        $this->assertSame(4, User::count());
    }

    public function test_backup_verification_recognises_registered_migration_paths_and_still_rejects_unknown_history(): void
    {
        $path = $this->dir.'/module-migrations';
        mkdir($path);
        $migration = '2027_07_01_000001_create_module_fixture';
        file_put_contents($path.'/'.$migration.'.php', '<?php return new class extends \Illuminate\Database\Migrations\Migration { public function up(): void {} };');
        app(Migrator::class)->path($path);
        DB::table('migrations')->insert(['migration' => $migration, 'batch' => 999]);
        $backup = app(Backups::class)->automatic();
        $facts = app(Backups::class)->verify($backup);
        $this->assertTrue($facts['ok']);
        $this->assertSame(0, $facts['pending_migrations']);

        DB::table('migrations')->insert(['migration' => '2027_07_01_000002_unknown_module_fixture', 'batch' => 999]);
        $unknown = app(Backups::class)->automatic();
        $this->assertFalse(app(Backups::class)->verify($unknown)['ok']);
    }
}
