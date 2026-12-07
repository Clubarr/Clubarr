<?php

namespace Tests\Feature\Database;

use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Updating from 0.33 (Phase 5): new statistics tables and two nullable check columns; existing checks kept; undone cleanly. */
class AnalyticsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATIONS = ['database/migrations/2027_03_01_000200_create_alerts.php', 'database/migrations/2027_03_01_000100_add_activity_analytics.php'];

    public function test_existing_server_checks_are_kept_when_the_statistics_tables_come_and_go(): void
    {
        foreach (self::MIGRATIONS as $migration) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $migration, '--force' => true]));
        }
        foreach (['play_sessions', 'activity_samples', 'activity_daily', 'alerts'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertFalse(Schema::hasColumn('server_checks', 'response_ms'));
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        DB::table('server_checks')->insert(['media_server_id' => $server->id, 'up' => true, 'checked_at' => now()]);

        foreach (array_reverse(self::MIGRATIONS) as $migration) {
            $this->assertSame(0, Artisan::call('migrate', ['--path' => $migration, '--force' => true]));
        }
        $check = ServerCheck::sole();
        $this->assertSame([true, null, null], [$check->up, $check->response_ms, $check->error]);
        $this->assertSame(100.0, ServerCheck::uptime($server, 1));
        foreach (['play_sessions', 'activity_samples', 'activity_daily', 'alerts'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }
}
