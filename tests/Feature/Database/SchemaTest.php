<?php

namespace Tests\Feature\Database;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

/** The database schema after every migration. */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_foreign_key_has_an_index_that_starts_with_it(): void
    {
        // SQLite (and PostgreSQL) make no index for a foreign key; without one, lookups by it and
        // deletes of the row it points at read the whole table.
        $missing = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $leading = array_map(fn (array $index) => $index['columns'][0] ?? null, Schema::getIndexes($table));
            foreach (Schema::getForeignKeys($table) as $key) {
                $column = $key['columns'][0];
                if (! in_array($column, $leading, true)) {
                    $missing[] = $table.'.'.$column;
                }
            }
        }

        $this->assertSame([], $missing, 'Foreign keys without an index: add one in a migration.');
    }

    public function test_index_names_fit_mariadb_and_postgresql(): void
    {
        // MariaDB allows 64 characters and PostgreSQL 63; SQLite has no limit, so catch it here.
        $long = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getIndexes($table) as $index) {
                if (strlen((string) $index['name']) > 63) {
                    $long[] = $index['name'];
                }
            }
        }

        $this->assertSame([], $long, 'Index names longer than 63 characters: give them a short explicit name.');
    }

    public function test_every_encrypted_attribute_is_stored_in_a_text_column(): void
    {
        // An encrypted value is 200+ characters; SQLite ignores a varchar's length, PostgreSQL and MariaDB don't.
        $narrow = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $model = new $class;
            foreach ($model->getCasts() as $column => $cast) {
                if (str_starts_with((string) $cast, 'encrypted') && Schema::hasColumn($model->getTable(), $column)
                    && ! in_array(Schema::getColumnType($model->getTable(), $column), ['text', 'mediumtext', 'longtext'], true)) {
                    $narrow[] = $model->getTable().'.'.$column.' ('.Schema::getColumnType($model->getTable(), $column).')';
                }
            }
        }

        $this->assertSame([], $narrow, 'Encrypted attributes in columns that may be too short.');
    }

    public function test_sqlite_is_configured_for_concurrent_use(): void
    {
        $config = config('database.connections.sqlite');
        $this->assertSame('wal', strtolower((string) $config['journal_mode']));
        $this->assertSame('IMMEDIATE', strtoupper((string) $config['transaction_mode']));
        $this->assertGreaterThanOrEqual(5000, (int) $config['busy_timeout']);
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        }
    }
}
