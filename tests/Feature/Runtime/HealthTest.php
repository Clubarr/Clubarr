<?php

namespace Tests\Feature\Runtime;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** /up is the container's health check (Dockerfile HEALTHCHECK). */
class HealthTest extends TestCase
{
    public function test_up_answers_when_the_database_answers(): void
    {
        $this->artisan('migrate', ['--force' => true]);
        $this->get('/up')->assertOk();
    }

    public function test_up_fails_when_the_database_can_not_be_opened(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => sys_get_temp_dir().'/clubarr-missing-'.bin2hex(random_bytes(4)).'/clubarr.sqlite']);
        DB::purge('sqlite');

        $this->get('/up')->assertStatus(500);
    }
}
