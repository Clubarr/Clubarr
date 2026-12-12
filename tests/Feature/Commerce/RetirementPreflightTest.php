<?php

namespace Tests\Feature\Commerce;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RetirementPreflightTest extends TestCase
{
    use RefreshDatabase;

    public function test_retirement_preflight_blocks_removal_when_legacy_work_remains_without_exposing_or_changing_records(): void
    {
        DB::table('commerce_outbox')->insert([
            'kind' => 'commerce.test',
            'key' => 'private-test-key',
            'payload' => json_encode(['private' => 'never-display-this']),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $before = DB::table('commerce_outbox')->get()->toArray();

        $this->assertSame(1, Artisan::call('clubarr:commerce-retirement-check', ['--json' => true]));
        $output = Artisan::output();
        $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($report['can_remove_runtime']);
        $this->assertSame(1, $report['commerce_tables']['commerce_outbox']);
        $this->assertSame(1, $report['pending']['commerce_outbox']);
        $this->assertStringNotContainsString('private-test-key', $output);
        $this->assertStringNotContainsString('never-display-this', $output);
        $this->assertEquals($before, DB::table('commerce_outbox')->get()->toArray());
    }

    public function test_retirement_preflight_reports_shared_entitlements_separately_and_does_not_change_them(): void
    {
        DB::table('member_entitlements')->insert([
            'source' => 'manual',
            'source_ref' => 'manual-retention-test',
            'starts_at' => now(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $before = DB::table('member_entitlements')->get()->toArray();

        Artisan::call('clubarr:commerce-retirement-check', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $report['shared']['member_entitlements']);
        $this->assertArrayNotHasKey('member_entitlements', $report['commerce_tables']);
        $this->assertEquals($before, DB::table('member_entitlements')->get()->toArray());
    }
}
