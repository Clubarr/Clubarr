<?php

namespace Tests\Feature\Database;

use App\Models\MediaRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Updating from 0.32 (Phase 4): four new tables and one nullable column; requests kept; undone cleanly. */
class AutomationMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATIONS = ['database/migrations/2027_02_01_000200_add_seerr_request_id.php', 'database/migrations/2027_02_01_000100_create_workflows.php'];

    public function test_existing_requests_are_kept_when_the_automation_tables_come_and_go(): void
    {
        foreach (self::MIGRATIONS as $migration) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $migration, '--force' => true]));
        }
        foreach (['workflows', 'workflow_versions', 'workflow_runs', 'workflow_run_steps'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertFalse(Schema::hasColumn('media_requests', 'seerr_request_id'));
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $id = DB::table('media_requests')->insertGetId(['user_id' => $member->id, 'type' => 'movie', 'tmdb_id' => 603, 'title' => 'The Matrix', 'created_at' => now()]);

        foreach (array_reverse(self::MIGRATIONS) as $migration) {
            $this->assertSame(0, Artisan::call('migrate', ['--path' => $migration, '--force' => true]));
        }
        $request = MediaRequest::findOrFail($id);
        $this->assertSame(['The Matrix', null], [$request->title, $request->seerr_request_id]);
        foreach (['workflows', 'workflow_versions', 'workflow_runs', 'workflow_run_steps'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }
}
