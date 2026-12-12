<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Membership\Entitlement;
use App\Models\MemberEntitlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoreEntitlementBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_can_read_and_create_shared_grants_without_commerce_enabled(): void
    {
        $member = User::factory()->create(['access_expires_at' => now()->addMonth()]);
        $original = $member->access_expires_at;
        $grant = MemberEntitlement::query()->create([
            'user_id' => $member->id,
            'source' => 'complimentary',
            'source_ref' => 'core-test',
            'starts_at' => now(),
            'ends_at' => $original,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('member_entitlements', ['id' => $grant->id, 'source_ref' => 'core-test']);
        $this->assertSame($grant->id, Entitlement::query()->findOrFail($grant->id)->id);
        $this->assertTrue($member->fresh()->access_expires_at->eq($original));
    }
}
