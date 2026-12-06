<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
