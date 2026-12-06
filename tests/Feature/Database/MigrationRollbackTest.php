<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Every migration can be undone and done again (on its own SQLite file, whatever the other tests use). */
class MigrationRollbackTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/clubarr-migrations-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        touch($this->dir.'/clubarr.sqlite');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->dir.'/clubarr.sqlite']);
        DB::purge('sqlite');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_all_migrations_roll_back_and_run_again(): void
    {
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $tables = count(DB::select("SELECT name FROM sqlite_master WHERE type = 'table'"));

        $this->assertSame(0, Artisan::call('migrate:reset', ['--force' => true]), Artisan::output());
        $this->assertSame(['migrations'], array_column(DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name'));

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($tables, count(DB::select("SELECT name FROM sqlite_master WHERE type = 'table'")));
    }
}
