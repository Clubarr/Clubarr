<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\MemberAccountProtection;
use App\Services\MemberAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StandaloneMemberProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_standalone_member_management_does_not_query_commerce_tables(): void
    {
        $member = User::factory()->create(['disabled_at' => now(), 'access_expires_at' => now()->addMonth()]);
        $this->app->instance(MemberAccountProtection::class, new MemberAccountProtection);
        DB::enableQueryLog();

        try {
            $this->assertSame([], app(MemberAdmin::class)->enable($member));
            $this->assertNull($member->fresh()->disabled_at);
            $this->assertTrue($member->delete());

            $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
            $this->assertStringNotContainsString('commerce_', $queries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertDatabaseMissing('users', ['id' => $member->id]);
    }
}
