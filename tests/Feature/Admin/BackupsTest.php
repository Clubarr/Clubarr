<?php

namespace Tests\Feature\Admin;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\BillingProfile;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Backups;
use App\Services\InvitationMaker;
use App\Services\SiteSettings;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/** Backups need a database file, so these tests use one in a temporary folder. */
class BackupsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/clubarr-backup-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        touch($this->dir.'/clubarr.sqlite');
        // Backups are for SQLite: these tests use their own file, whatever database the other tests use.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->dir.'/clubarr.sqlite', 'clubarr.backup_path' => $this->dir.'/backups']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function useKey(string $raw): void
    {
        config(['app.key' => 'base64:'.base64_encode($raw)]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    public function test_admin_can_download_and_restore_a_backup_from_settings(): void
    {
        $this->useKey(str_repeat('a', 32));
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $settings = app(SiteSettings::class);
        $settings->set(['site_name' => 'Before', 'admin_2fa_required' => '0']);

        $this->studio('/admin/settings?tab=backup', 'AdminSettings')->assertJsonPath('props.tab', 'backup');
        $this->post('/admin/backups', [])->assertRedirect('/admin/settings?tab=backup');
        $name = Backups::list()[0]['name'];
        $this->post('/admin/backups/download', ['password' => 'backup secret', 'password_confirmation' => 'backup secret'])
            ->assertDownload()->assertHeader('Cache-Control', 'no-store, private');

        $settings->set(['site_name' => 'After']);
        $this->post('/admin/backups/restore', ['source' => 'automatic', 'backup' => $name])->assertSessionHasErrors('understood');
        $this->assertSame('After', $settings->get('site_name'));
        $this->post('/admin/backups/restore', ['source' => 'automatic', 'backup' => $name, 'understood' => true])
            ->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->assertSame('Before', $settings->get('site_name'));
    }

    public function test_a_downloaded_backup_needs_its_password_and_moves_to_another_key(): void
    {
        $this->useKey(str_repeat('a', 32));
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'server-key-123']);
        $server->update(['request_settings' => ['movie' => ['url' => 'http://radarr.local', 'key' => 'radarr-backup-key', 'profile' => 3, 'root' => '/movies']]]);
        [, $code] = app(InvitationMaker::class)->create(['label' => 'Guest'], [$server->id => ['library_ids' => null]], null);
        app(SiteSettings::class)->set(['seerr_api_key' => 'seerr-secret', 'site_name' => 'Waffles']);
        User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'x']);

        BillingProfile::query()->create(['user_id' => User::where('email', 'anna@example.com')->sole()->id, 'name' => 'Anna', 'country' => 'DK', 'address' => ['city' => 'Aarhus']]);
        GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Fixture',
            'credentials' => ['key' => 'synthetic-key'], 'webhook_secret' => 'test-hook', 'previous_webhook_secret' => 'old-hook']);
        $file = app(Backups::class)->export('correct horse battery');
        $this->assertStringNotContainsString('server-key-123', $file);
        // The email includes a character that cannot occur in the base64 envelope.
        $this->assertStringNotContainsString('anna@example.com', $file);

        // Another installation: other key, other data.
        $this->useKey(str_repeat('b', 32));
        MediaServer::query()->delete();
        app(SiteSettings::class)->set(['site_name' => 'Other']);

        try {
            app(Backups::class)->restoreFile($file, 'wrong password!');
            $this->fail('A wrong password must not restore.');
        } catch (RuntimeException $e) {
            $this->assertSame('Wrong password, or the file is damaged.', $e->getMessage());
        }
        $this->assertSame('Other', app(SiteSettings::class)->get('site_name'));

        app(Backups::class)->restoreFile($file, 'correct horse battery');

        $this->assertSame(['city' => 'Aarhus'], BillingProfile::sole()->address);
        $this->assertSame('Anna', BillingProfile::sole()->name);
        $this->assertSame(['key' => 'synthetic-key'], GatewayAccount::sole()->credentials);
        $this->assertSame('test-hook', GatewayAccount::sole()->webhook_secret);
        $this->assertSame('old-hook', GatewayAccount::sole()->previous_webhook_secret);
        $this->assertSame('Waffles', app(SiteSettings::class)->get('site_name'));
        $this->assertSame('server-key-123', MediaServer::sole()->api_key); // readable with this key
        $this->assertSame('radarr-backup-key', MediaServer::sole()->request_settings['movie']['key']);
        $this->assertSame($code, Invitation::sole()->code());
        $this->assertSame('seerr-secret', app(SiteSettings::class)->get('seerr_api_key'));
        $this->assertSame('Anna', User::where('email', 'anna@example.com')->sole()->name);
        $this->assertNotEmpty(glob($this->dir.'/backups/clubarr-before-restore-*.sqlite'));
        $this->assertNotEquals($server->getRawOriginal('api_key'), DB::table('media_servers')->value('api_key'));
    }

    public function test_unreadable_commerce_secrets_abort_before_replacing_the_live_database(): void
    {
        $this->useKey(str_repeat('a', 32));
        $gateway = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Fixture']);
        DB::table('commerce_gateway_accounts')->where('id', $gateway->id)->update(['credentials' => 'invalid']);
        $file = app(Backups::class)->export('test password');
        $this->useKey(str_repeat('b', 32));
        app(SiteSettings::class)->set(['site_name' => 'Live']);
        try {
            app(Backups::class)->restoreFile($file, 'test password');
            $this->fail('Restore should have stopped.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('unreadable plugin or billing data', $error->getMessage());
        }
        $this->assertSame('Live', DB::table('settings')->where('key', 'site_name')->value('value'));
    }

    public function test_an_older_downloaded_backup_gains_the_new_request_settings_column_after_restore(): void
    {
        $this->useKey(str_repeat('a', 32));
        $migration = require database_path('migrations/2026_12_13_000100_add_direct_media_requests.php');
        $migration->down();
        DB::table('migrations')->where('migration', '2026_12_13_000100_add_direct_media_requests')->delete();
        MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'legacy-key']);
        $file = app(Backups::class)->export('backup secret');
        $this->useKey(str_repeat('b', 32));

        app(Backups::class)->restoreFile($file, 'backup secret');

        $this->assertSame('legacy-key', MediaServer::sole()->api_key);
        $this->assertNull(MediaServer::sole()->request_settings);
    }

    public function test_automatic_backups_keep_the_newest_seven_and_restore_by_name_only(): void
    {
        foreach (range(1, 9) as $i) {
            $name = app(Backups::class)->automatic();
            touch($this->dir.'/backups/'.$name, time() - (100 - $i));
            $this->travel(1)->seconds();
        }
        $this->assertCount(Backups::KEEP, Backups::list());

        $this->expectException(RuntimeException::class);
        app(Backups::class)->restoreAutomatic('../clubarr.sqlite');
    }

    public function test_a_file_that_is_not_a_backup_is_refused_and_nothing_changes(): void
    {
        app(SiteSettings::class)->set(['site_name' => 'Kept']);
        foreach (['hello', "CLUBARR-BACKUP-1\n".base64_encode(random_bytes(80))] as $junk) {
            try {
                app(Backups::class)->restoreFile($junk, 'whatever-password');
                $this->fail('Junk must not restore.');
            } catch (RuntimeException) {
            }
        }
        $this->assertSame('Kept', app(SiteSettings::class)->get('site_name'));
        $this->assertInstanceOf(Encrypter::class, app('encrypter'));
    }

    public function test_the_database_runs_in_wal_mode_and_a_restore_never_replays_the_old_log(): void
    {
        $this->assertSame('wal', strtolower((string) DB::selectOne('PRAGMA journal_mode')->journal_mode));
        User::create(['name' => 'Kept', 'email' => 'kept@example.com', 'password' => 'Member-pass-1']);
        $name = app(Backups::class)->automatic();

        // After the backup: a row written by another process (the queue worker), left in the -wal file.
        User::create(['name' => 'Later', 'email' => 'later@example.com', 'password' => 'Member-pass-1']);
        $other = new \PDO('sqlite:'.$this->dir.'/clubarr.sqlite');
        $other->exec("PRAGMA journal_mode = WAL; PRAGMA wal_autocheckpoint = 0; UPDATE users SET name = 'Changed elsewhere'");
        $this->assertGreaterThan(0, filesize($this->dir.'/clubarr.sqlite-wal'));

        $signals = [];
        Event::listen(KeyWritten::class, function (KeyWritten $e) use (&$signals) {
            if ($e->key === 'illuminate:queue:restart') {
                $signals[] = $e->key;
            }
        });
        app(Backups::class)->restoreAutomatic($name);
        $other = null;

        $this->assertSame(['Kept'], User::pluck('name')->all());
        $this->assertSame('ok', DB::selectOne('PRAGMA integrity_check')->integrity_check);
        $this->assertTrue(! file_exists($this->dir.'/clubarr.sqlite-wal') || filesize($this->dir.'/clubarr.sqlite-wal') === 0
            || DB::selectOne('PRAGMA wal_checkpoint')->busy === 0);
        // The queue worker was told to restart (in the database it was using before the swap).
        $this->assertCount(1, $signals);
    }

    public function test_an_update_backs_up_the_database_only_when_migrations_are_waiting(): void
    {
        User::create(['name' => 'Before the update', 'email' => 'before@example.com', 'password' => 'Member-pass-1']);
        $this->artisan('clubarr:backup', ['--before-update' => true])->assertSuccessful();
        $this->assertSame([], glob($this->dir.'/backups/clubarr-before-update-*.sqlite') ?: []);

        Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);
        $this->artisan('clubarr:backup', ['--before-update' => true])->assertSuccessful();
        $saved = glob($this->dir.'/backups/clubarr-before-update-*.sqlite') ?: [];
        $this->assertCount(1, $saved);
        $this->assertSame(['Before the update'], (new \PDO('sqlite:'.$saved[0]))->query('SELECT name FROM users')->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertContains(basename($saved[0]), array_column(Backups::list(), 'name'));
    }

    public function test_an_update_does_not_migrate_when_the_backup_can_not_be_made(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);
        File::deleteDirectory($this->dir.'/backups');
        touch($this->dir.'/backups'); // a file where the folder should be: nothing can be saved there

        $this->artisan('clubarr:backup', ['--before-update' => true])->assertFailed();
    }

    public function test_a_new_empty_database_needs_no_backup_before_migrating(): void
    {
        // A really new database: an empty file (db:wipe's in-place clearing can corrupt SQLite's schema page in tests).
        DB::purge('sqlite');
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($this->dir.'/clubarr.sqlite'.$suffix);
        }
        touch($this->dir.'/clubarr.sqlite');
        $this->artisan('clubarr:backup', ['--before-update' => true])->assertSuccessful();
        $this->assertSame([], glob($this->dir.'/backups/*') ?: []);
    }
}
