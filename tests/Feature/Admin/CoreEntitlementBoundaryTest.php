<?php

namespace Tests\Feature\Admin;

use App\Models\MemberEntitlement;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CoreEntitlementBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_can_read_and_create_shared_grants_without_a_payment_runtime(): void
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
        $this->assertSame($grant->id, MemberEntitlement::query()->findOrFail($grant->id)->id);
        $this->assertTrue($member->fresh()->access_expires_at->eq($original));
    }

    public function test_grant_source_reference_is_unique(): void
    {
        $member = User::factory()->create();
        $attributes = ['user_id' => $member->id, 'source' => 'complimentary', 'source_ref' => 'unique-grant',
            'starts_at' => now(), 'status' => 'active'];
        MemberEntitlement::query()->create($attributes);
        $this->expectException(UniqueConstraintViolationException::class);
        MemberEntitlement::query()->create($attributes);
    }

    public function test_grant_origin_cannot_be_changed(): void
    {
        $member = User::factory()->create();
        $grant = MemberEntitlement::query()->create(['user_id' => $member->id, 'source' => 'complimentary',
            'source_ref' => 'immutable-grant', 'starts_at' => now(), 'status' => 'active']);

        $this->expectException(LogicException::class);
        $grant->update(['source_ref' => 'rewritten']);
    }
}
