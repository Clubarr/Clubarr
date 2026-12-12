<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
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

        $this->assertEmpty(collect(AdminNavigation::links($admin))->keys()->filter(fn (string $key) => str_starts_with($key, 'commerce-')));
        $this->assertEmpty(collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => preg_match('#(^|/)(commerce|store|billing)(/|$)#', $route->uri()) === 1));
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
}
