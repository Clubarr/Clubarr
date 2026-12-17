<?php

namespace Tests\Feature\Plugins;

use App\Plugins\InvalidPlugin;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Real plugin DDL implicitly commits on MariaDB; do not wrap these tests in RefreshDatabase. */
class PluginLifecycleMigrationTest extends TestCase
{
    use BuildsPlugins, DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePluginFolder();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('hello_greetings');
        DB::table('migrations')->where('migration', '2027_01_01_000000_create_hello_greetings')->delete();
        Plugins::forget();
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    private function manager(): PluginManager
    {
        return app(PluginManager::class);
    }

    public function test_lifecycle_guard_blocks_disabling_and_uninstalling_with_outstanding_work(): void
    {
        $plugin = $this->manager()->install($this->helloPackage(extra: '$x->lifecycleGuard(fn () => ! \\Illuminate\\Support\\Facades\\DB::table("hello_greetings")->exists());',
            override: ['sdk' => '2', 'permissions' => ['workflow', 'hooks', 'widgets', 'database', 'lifecycle']]), 'upload', null, true);
        $this->manager()->enable($plugin);
        DB::table('hello_greetings')->insert(['id' => 1]);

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

        DB::table('hello_greetings')->delete();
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
}
