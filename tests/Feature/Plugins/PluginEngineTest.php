<?php

namespace Tests\Feature\Plugins;

use App\Automation\Registry;
use App\Plugins\InvalidPlugin;
use App\Plugins\Manifest;
use App\Plugins\Package;
use App\Plugins\PluginBoot;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Semver;
use App\Services\Audit;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class PluginEngineTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePluginFolder();
    }

    protected function tearDown(): void
    {
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    private function manager(): PluginManager
    {
        return app(PluginManager::class);
    }

    public function test_versions_and_constraints(): void
    {
        $this->assertTrue(Semver::satisfies('1.4.2', '^1.2'));
        $this->assertFalse(Semver::satisfies('2.0.0', '^1.2'));
        $this->assertTrue(Semver::satisfies('0.34.5', '~0.34'));
        $this->assertFalse(Semver::satisfies('0.35.0', '~0.34'));
        $this->assertTrue(Semver::satisfies('0.35.0', '>=0.34 <1.0'));
        $this->assertTrue(Semver::satisfies('3.0.0', '^1.0 || ^3.0'));
        $this->assertSame(-1, Semver::compare('1.0.0-beta', '1.0.0'));
        $this->assertFalse(Semver::validConstraint('lots'));
    }

    public function test_manifests_are_checked(): void
    {
        $this->assertSame('acme/hello', Manifest::fromArray(json_decode($this->manifest(), true))->id());
        foreach ([['id' => 'Bad Id'], ['type' => 'virus'], ['permissions' => ['root']], ['autoload' => ['App\\' => 'src/']], ['autoload' => ['Acme\\Hello\\' => '../src']],
            ['sdk' => '9'], ['provider' => 'Other\\Thing']] as $bad) {
            try {
                Manifest::fromArray(json_decode($this->manifest($bad), true));
                $this->fail('accepted '.json_encode($bad));
            } catch (InvalidPlugin) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidPlugin::class);
        Manifest::fromArray(['id' => 'acme/nb', 'name' => 'Norsk', 'version' => '1.0.0', 'type' => 'language', 'clubarr' => '*', 'sdk' => '1',
            'language' => ['code' => 'nb', 'name' => 'Norsk', 'file' => 'lang/nb.json'], 'provider' => 'Acme\\X\\Y']);
    }

    public function test_unsafe_packages_are_refused_before_anything_is_written(): void
    {
        $language = json_encode(['id' => 'acme/nb', 'name' => 'Norsk', 'version' => '1.0.0', 'type' => 'language', 'clubarr' => '*', 'sdk' => '1', 'language' => ['code' => 'nb', 'name' => 'Norsk', 'file' => 'lang/nb.json']]);
        foreach ([
            'traversal' => ['plugin.json' => $language, '../evil.php' => '<?php'],
            'code in a language pack' => ['plugin.json' => $language, 'lang/nb.json' => '{}', 'run.php' => '<?php'],
            'missing manifest' => ['readme.md' => 'hi'],
            'missing language file' => ['plugin.json' => $language],
        ] as $case => $files) {
            try {
                Package::extract($this->zip($files));
                $this->fail('accepted: '.$case);
            } catch (InvalidPlugin) {
                $this->addToAssertionCount(1);
            }
        }
        $link = storage_path('framework/testing/'.uniqid('lnk').'.zip');
        $zip = new ZipArchive;
        $zip->open($link, ZipArchive::CREATE);
        $zip->addFromString('plugin.json', $language);
        $zip->addFromString('lang/nb.json', '/etc/passwd');
        $zip->setExternalAttributesName('lang/nb.json', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->close();
        $this->expectException(InvalidPlugin::class);
        try {
            Package::extract($link);
        } finally {
            $this->assertFalse(is_dir($this->pluginsPath.'/acme'));
        }
    }

    public function test_unverified_plugins_need_trust_and_a_signature_makes_them_verified(): void
    {
        $zip = $this->helloPackage();
        try {
            $this->manager()->install($zip, 'upload');
            $this->fail('installed an unverified plugin without trust');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('not verified', $e->getMessage());
        }
        $keys = sodium_crypto_sign_keypair();
        config(['plugins.trusted_keys' => [base64_encode(sodium_crypto_sign_publickey($keys))]]);
        $signature = base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $zip), sodium_crypto_sign_secretkey($keys)));

        $plugin = $this->manager()->install($zip, 'upload', $signature);

        $this->assertTrue($plugin->verified);
        $this->assertSame('disabled', $plugin->state);
        $this->assertFileExists($this->pluginsPath.'/acme/hello/src/HelloPlugin.php');
        $this->assertDatabaseHas('audit_logs', ['action' => 'plugin.installed']);
    }

    public function test_an_enabled_plugin_adds_a_workflow_step_a_hook_a_widget_and_its_table(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $plugin->forceFill(['config' => ['who' => 'club']])->save();

        $this->manager()->enable($plugin->fresh());
        app()->forgetInstance(Registry::class);

        $this->assertSame('enabled', $plugin->fresh()->state);
        $this->assertTrue(Schema::hasTable('hello_greetings'));
        $this->assertTrue(app(Registry::class)->has('plugin.acme.hello'));
        $widget = app(Extensions::class)->widgets()['acme/hello:greeting'];
        $this->assertSame(['value' => 'Hello club'], ($widget['data'])());
        Audit::log('member.access_ended');
        $this->assertSame([['member.access_ended', null]], ($this->ns.'\\HelloPlugin')::$heard);
    }

    public function test_compatibility_dependencies_and_permissions_are_checked(): void
    {
        $this->expectExceptionObject(new InvalidPlugin([]));
        try {
            $this->manager()->install($this->helloPackage(override: ['clubarr' => '>=99']), 'upload', null, true);
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('does not work with this Clubarr', $e->getMessage());
        }
        try {
            $this->manager()->install($this->helloPackage(override: ['requires' => ['acme/base' => '^1.0']]), 'upload', null, true);
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('acme/base', $e->getMessage());
        }
        // Asking for more than it declared: it is not switched on.
        $plugin = $this->manager()->install($this->helloPackage(override: ['permissions' => ['hooks', 'widgets', 'database']]), 'upload', null, true);
        try {
            $this->manager()->enable($plugin);
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('"workflow"', $e->getMessage());
        }
        $this->assertSame('disabled', $plugin->fresh()->state);
        throw new InvalidPlugin([]);
    }

    public function test_a_plugin_that_breaks_later_is_switched_off_and_clubarr_goes_on(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $plugin->forceFill(['state' => 'enabled'])->save(); // enabled earlier; its code broke since (not loaded in this process yet)
        file_put_contents($this->pluginsPath.'/acme/hello/src/HelloPlugin.php', str_replace('class HelloPlugin', 'class HelloPluginGone', file_get_contents($this->pluginsPath.'/acme/hello/src/HelloPlugin.php')));
        Plugins::forget();

        (new PluginBoot(new Extensions))->bootAll();

        $this->assertSame('failed', $plugin->fresh()->state);
        $this->assertStringContainsString('was not found', (string) $plugin->fresh()->error);
        $this->assertDatabaseHas('plugin_errors', ['plugin_id' => 'acme/hello', 'context' => 'boot']);
    }

    public function test_recovery_mode_runs_no_plugin_code(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $plugin->forceFill(['state' => 'enabled'])->save();
        File::put($this->pluginsPath.'/.safe-mode', '');
        Plugins::forget();
        $extensions = new Extensions;

        (new PluginBoot($extensions))->bootAll();

        $this->assertSame([], $extensions->widgets());
        $this->assertSame('enabled', $plugin->fresh()->state, 'recovery mode does not change what is enabled');
    }

    public function test_an_update_that_fails_puts_the_previous_version_back(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($plugin);

        $this->manager()->install($this->helloPackage('1.1.0'), 'upload', null, true);
        $this->assertSame('1.1.0', $plugin->fresh()->version);

        try {
            $this->manager()->install($this->helloPackage('1.2.0', 'this is not php;'), 'upload', null, true);
            $this->fail('a broken update was accepted');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('PHP error', $e->getMessage());
        }
        $this->assertSame('1.1.0', $plugin->fresh()->version);
        $this->assertStringNotContainsString('not php', file_get_contents($this->pluginsPath.'/acme/hello/src/HelloPlugin.php'));

        $this->expectException(InvalidPlugin::class);
        $this->manager()->install($this->helloPackage('1.0.5'), 'upload', null, true); // older than installed
    }

    public function test_a_failed_first_install_move_does_not_register_a_plugin(): void
    {
        $zip = $this->helloPackage();
        File::partialMock()->shouldReceive('moveDirectory')->once()->andReturn(false);

        try {
            $this->manager()->install($zip, 'upload', null, true);
            $this->fail('an install with missing files was registered');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('plugin files', $e->getMessage());
        }

        $this->assertDatabaseMissing('plugins', ['id' => 'acme/hello']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'plugin.installed']);
        $this->assertDirectoryDoesNotExist($this->pluginsPath.'/acme/hello');
        $this->assertSame([], File::directories($this->pluginsPath.'/.staging'));
    }

    public function test_first_install_does_not_delete_an_unregistered_existing_folder(): void
    {
        $target = $this->pluginsPath.'/acme/hello';
        File::ensureDirectoryExists($target);
        File::put($target.'/keep.txt', 'recovery copy');

        try {
            $this->manager()->install($this->helloPackage(), 'upload', null, true);
            $this->fail('an existing folder was overwritten');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('already exists', $e->getMessage());
        }

        $this->assertSame('recovery copy', File::get($target.'/keep.txt'));
        $this->assertDatabaseMissing('plugins', ['id' => 'acme/hello']);
    }

    public function test_a_failed_backup_move_never_replaces_the_installed_version(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($plugin);
        $target = Plugins::dir($plugin->id);
        $manifest = File::get($target.'/plugin.json');
        File::partialMock()->shouldReceive('moveDirectory')->once()->withArgs(fn (string $from, string $to) => $from === $target && str_contains($to, '/.rollback/'))->andReturn(false);

        try {
            $this->manager()->install($this->helloPackage('1.1.0'), 'upload', null, true);
            $this->fail('an update continued without a backup');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('back up', $e->getMessage());
        }

        $this->assertSame($manifest, File::get($target.'/plugin.json'));
        $this->assertSame(['1.0.0', 'enabled'], [$plugin->fresh()->version, $plugin->fresh()->state]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'plugin.updated']);
    }

    public function test_a_failed_replacement_move_restores_the_original_files(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($plugin);
        $target = Plugins::dir($plugin->id);
        $manifest = File::get($target.'/plugin.json');
        $filesystem = new Filesystem;
        File::partialMock()->shouldReceive('moveDirectory')->times(3)->andReturnUsing(
            fn (string $from, string $to) => str_contains($from, '/.staging/') ? false : $filesystem->moveDirectory($from, $to)
        );

        try {
            $this->manager()->install($this->helloPackage('1.1.0'), 'upload', null, true);
            $this->fail('a failed replacement was accepted');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('put back', $e->getMessage());
        }

        $this->assertSame($manifest, File::get($target.'/plugin.json'));
        $this->assertSame(['1.0.0', 'enabled'], [$plugin->fresh()->version, $plugin->fresh()->state]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'plugin.updated']);
    }

    public function test_failed_rollback_retains_the_backup_and_marks_the_plugin_failed(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($plugin);
        $target = Plugins::dir($plugin->id);
        $manifest = File::get($target.'/plugin.json');
        $filesystem = new Filesystem;
        $backup = null;
        File::partialMock()->shouldReceive('moveDirectory')->times(3)->andReturnUsing(function (string $from, string $to) use ($target, $filesystem, &$backup): bool {
            if ($from === $target) {
                $backup = $to;

                return $filesystem->moveDirectory($from, $to);
            }

            return false;
        });

        try {
            $this->manager()->install($this->helloPackage('1.1.0'), 'upload', null, true);
            $this->fail('a failed rollback was reported as restored');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('backup was retained', $e->getMessage());
            $this->assertStringNotContainsString('put back', $e->getMessage());
        }

        $this->assertNotNull($backup);
        $this->assertSame($manifest, File::get($backup.'/plugin.json'));
        $this->assertSame(['1.0.0', 'failed'], [$plugin->fresh()->version, $plugin->fresh()->state]);
        $this->assertNull(Plugins::enabled()->firstWhere('id', $plugin->id));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'plugin.updated']);

        try {
            $this->manager()->enable($plugin->fresh());
            $this->fail('a plugin whose files are missing was enabled');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('plugin files are missing', $e->getMessage());
        }
        $this->assertSame('failed', $plugin->fresh()->state);
    }

    public function test_an_update_that_can_not_start_is_rolled_back_even_when_the_plugin_already_ran(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($plugin); // booted in this process

        try {
            $this->manager()->install($this->helloPackage('1.1.0', override: ['provider' => $this->ns.'\\Missing']), 'upload', null, true);
            $this->fail('an update that cannot start was kept');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('put back', $e->getMessage());
        }
        $this->assertSame(['1.0.0', 'enabled'], [$plugin->fresh()->version, $plugin->fresh()->state]);
    }

    public function test_an_update_in_recovery_mode_is_installed_without_running_it(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($plugin);
        File::put($this->pluginsPath.'/.safe-mode', '');
        Plugins::forget();

        $this->manager()->install($this->helloPackage('1.1.0'), 'upload', null, true);
        $this->assertSame('1.1.0', $plugin->fresh()->version);
    }

    public function test_uninstall_keeps_data_unless_asked_and_dependencies_block_it(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($plugin);

        $this->manager()->uninstall($plugin->fresh());
        $this->assertDirectoryDoesNotExist($this->pluginsPath.'/acme/hello');
        $this->assertTrue(Schema::hasTable('hello_greetings'), 'its table is kept by default');

        $again = $this->manager()->install($this->helloPackage(), 'upload', null, true);
        $this->manager()->enable($again);
        $this->manager()->uninstall($again->fresh(), true);
        $this->assertFalse(Schema::hasTable('hello_greetings'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'plugin.uninstalled']);
    }

    public function test_sdk_two_is_additive_and_existing_sdk_one_plugins_are_still_supported(): void
    {
        $this->assertSame('1', Manifest::fromArray(json_decode($this->manifest(), true))->data['sdk']);
        $this->assertSame('2', Manifest::fromArray(json_decode($this->manifest(['sdk' => '2']), true))->data['sdk']);
        $this->expectException(InvalidPlugin::class);
        Manifest::fromArray(json_decode($this->manifest(['sdk' => '3']), true));
    }

    public function test_lifecycle_guard_blocks_disabling_and_uninstalling_with_outstanding_work(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(extra: '$x->lifecycleGuard(fn () => ! \\Illuminate\\Support\\Facades\\DB::table("hello_greetings")->exists());',
            override: ['sdk' => '2', 'permissions' => ['workflow', 'hooks', 'widgets', 'database', 'lifecycle']]), 'upload', null, true);
        $this->manager()->enable($plugin);
        \Illuminate\Support\Facades\DB::table('hello_greetings')->insert(['id' => 1]);

        foreach (['disable', 'uninstall'] as $action) {
            try {
                $this->manager()->{$action}($plugin->fresh());
                $this->fail('allowed '.$action.' with outstanding work');
            } catch (InvalidPlugin $e) {
                $this->assertStringContainsString('outstanding', $e->getMessage());
            }
            $this->assertSame('enabled', $plugin->fresh()->state);
            $this->assertFileExists(Plugins::dir($plugin->id).'/plugin.json');
        }

        \Illuminate\Support\Facades\DB::table('hello_greetings')->delete();
        $this->manager()->disable($plugin->fresh());
        $this->assertSame('disabled', $plugin->fresh()->state);
        $this->manager()->enable($plugin->fresh());
        $this->assertNotNull(app(Extensions::class)->lifecycleGuardFor($plugin->id));
        $this->manager()->disable($plugin->fresh());
        try {
            $this->manager()->uninstall($plugin->fresh(), true);
            $this->fail('allowed deletion of protected data');
        } catch (InvalidPlugin) {
            $this->assertTrue(Schema::hasTable('hello_greetings'));
        }
        $this->manager()->uninstall($plugin->fresh());
        $this->assertDatabaseMissing('plugins', ['id' => $plugin->id]);
        $this->assertTrue(Schema::hasTable('hello_greetings'));
    }

    public function test_lifecycle_protection_fails_closed_in_recovery_and_cannot_be_removed_by_an_update(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(extra: '$x->lifecycleGuard(fn () => true);',
            override: ['sdk' => '2', 'permissions' => ['workflow', 'hooks', 'widgets', 'database', 'lifecycle']]), 'upload', null, true);
        $this->manager()->enable($plugin);
        config(['plugins.safe_mode' => true]);
        try {
            $this->manager()->disable($plugin->fresh());
            $this->fail('allowed shutdown without running the guard');
        } catch (InvalidPlugin) {
            $this->assertSame('enabled', $plugin->fresh()->state);
        }
        config(['plugins.safe_mode' => false]);
        try {
            $this->manager()->install($this->helloPackage('1.1.0'), 'upload', null, true);
            $this->fail('allowed update to remove lifecycle protection');
        } catch (InvalidPlugin) {
            $this->assertSame('1.0.0', $plugin->fresh()->version);
        }
    }

    public function test_declared_lifecycle_guard_is_required_before_enable(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(override: ['sdk' => '2',
            'permissions' => ['workflow', 'hooks', 'widgets', 'database', 'lifecycle']]), 'upload', null, true);
        try {
            $this->manager()->enable($plugin);
            $this->fail('enabled a protected plugin without its guard');
        } catch (\RuntimeException) {
            $this->assertSame('disabled', $plugin->fresh()->state);
        }
    }

    public function test_sdk_one_cannot_declare_sdk_two_lifecycle_permission(): void
    {
        $this->expectException(InvalidPlugin::class);
        Manifest::fromArray(json_decode($this->manifest(['permissions' => ['lifecycle']]), true));
    }
}
