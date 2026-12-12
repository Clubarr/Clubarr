<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class StandaloneRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_standalone_clubarr_has_no_payment_runtime_or_bundled_commerce_package(): void
    {
        $this->assertFalse(class_exists('App\\Commerce\\CommerceServiceProvider'));
        $this->assertFileDoesNotExist(base_path('plugins/clubarr/commerce/plugin.json'));
        $this->assertDirectoryDoesNotExist(resource_path('js/commerce'));
    }

    public function test_standalone_clubarr_exposes_no_commerce_routes_or_navigation(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertEmpty(collect(AdminNavigation::links($admin))->keys()->filter(fn (string $key) => str_starts_with($key, 'commerce-'))->all());
        $this->assertEmpty(collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => preg_match('#(^|/)(commerce|store|billing)(/|$)#', $route->uri()) === 1)->all());
        $this->assertTrue(Route::has('filament.app.studio.access'));
        $this->assertTrue(Route::has('filament.admin.studio.plugins'));
    }

    public function test_standalone_schema_has_no_financial_tables_but_keeps_membership_and_plugin_sdk(): void
    {
        $tables = Schema::getTableListing(null, false);

        $this->assertEmpty(array_filter($tables, fn (string $table) => str_starts_with($table, 'commerce_')));
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('invitations'));
        $this->assertTrue(Schema::hasTable('member_entitlements'));
        $this->assertTrue(Schema::hasTable('plugin_webhook_inbox'));
        $this->assertTrue(Schema::hasTable('plugin_effect_outbox'));
    }

    public function test_migration_guard_refuses_legacy_records_without_removing_them(): void
    {
        $migration = require database_path('migrations/2027_06_27_000100_retire_empty_commerce_schema.php');
        // A synthetic legacy schema, kept separate from normal member data.
        $member = User::factory()->create();
        Schema::create('commerce_retirement_fixture', function ($table) {
            $table->id();
            $table->string('payload');
        });
        DB::table('commerce_retirement_fixture')->insert(['payload' => 'keep this']);
        try {
            $migration->up();
            $this->fail('Unsafe retirement should be refused.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Legacy Commerce data', $error->getMessage());
        } finally {
            $this->assertDatabaseHas('commerce_retirement_fixture', ['payload' => 'keep this']);
            $this->assertDatabaseHas('users', ['id' => $member->id]);
            Schema::drop('commerce_retirement_fixture');
        }
    }

    public function test_read_only_preflight_reports_clean_standalone_schema(): void
    {
        $this->assertSame(0, Artisan::call('clubarr:commerce-retirement-check', ['--json' => true]));
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['can_remove_runtime']);
        $this->assertSame([], $report['commerce_tables']);
    }
}
