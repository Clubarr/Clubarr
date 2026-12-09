<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Membership\Entitlement;
use App\Commerce\Membership\LegacyEntitlements;
use App\Commerce\Membership\MembershipProjection;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EntitlementFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function grant(User $member, string $ref, ?Carbon $end, string $status = 'active', ?Carbon $start = null): Entitlement
    {
        return Entitlement::query()->create([
            'user_id' => $member->id, 'source' => 'complimentary', 'source_ref' => $ref,
            'starts_at' => $start ?? now()->subDay(), 'ends_at' => $end, 'status' => $status,
        ]);
    }

    private function enableCommerce(): void
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '1']);
    }

    public function test_commerce_off_leaves_members_untouched_and_creates_no_legacy_grants(): void
    {
        $end = now()->addMonth()->startOfSecond();
        $member = User::factory()->create(['access_expires_at' => $end]);
        $this->assertNull(app(LegacyEntitlements::class)->capture($member));
        $this->assertTrue(app(MembershipProjection::class)->preview($member)->eq($end));
        $this->assertDatabaseCount('member_entitlements', 0);
    }

    public function test_legacy_capture_is_idempotent_and_preserves_existing_access(): void
    {
        $this->enableCommerce();
        $end = now()->addMonth()->startOfSecond();
        $member = User::factory()->create(['access_expires_at' => $end]);
        $capture = app(LegacyEntitlements::class);
        $first = $capture->capture($member);
        $this->assertNotNull($first);
        $this->assertSame('legacy', $first->source);
        $this->assertTrue($first->ends_at->eq($end));
        $this->assertSame($first->id, $capture->capture($member)->id);
        $this->assertDatabaseCount('member_entitlements', 1);
        $this->assertTrue($member->fresh()->access_expires_at->eq($end));
    }

    public function test_unlimited_legacy_access_stays_unlimited_and_expired_access_is_not_revived(): void
    {
        $this->enableCommerce();
        $capture = app(LegacyEntitlements::class);
        $projection = app(MembershipProjection::class);
        $unlimited = User::factory()->create(['access_expires_at' => null]);
        $expired = User::factory()->create(['access_expires_at' => now()->subDay()]);
        $this->assertNull($capture->capture($unlimited)->ends_at);
        $this->assertNull($projection->preview($unlimited));
        $this->assertSame('ended', $capture->capture($expired)->status);
        $this->assertTrue($projection->preview($expired)->isPast());
    }

    public function test_projection_uses_latest_current_grant_and_never_mutates_member(): void
    {
        $this->enableCommerce();
        $member = User::factory()->create(['access_expires_at' => now()->addDays(10)->startOfSecond()]);
        app(LegacyEntitlements::class)->capture($member);
        $longer = now()->addDays(30)->startOfSecond();
        $this->grant($member, 'shorter', now()->addDays(5));
        $this->grant($member, 'longer', $longer);
        $this->grant($member, 'future', now()->addYear(), 'active', now()->addMonth());
        $this->grant($member, 'revoked', null, 'revoked');
        $this->grant($member, 'suspended', null, 'suspended');
        $this->assertTrue(app(MembershipProjection::class)->preview($member)->eq($longer));
        $this->assertTrue($member->fresh()->access_expires_at->eq($member->access_expires_at));
    }

    public function test_indefinite_active_grant_wins_and_revoking_it_does_not_remove_other_grants(): void
    {
        $this->enableCommerce();
        $end = now()->addDays(10)->startOfSecond();
        $member = User::factory()->create(['access_expires_at' => $end]);
        app(LegacyEntitlements::class)->capture($member);
        $unlimited = $this->grant($member, 'unlimited', null);
        $projection = app(MembershipProjection::class);
        $this->assertNull($projection->preview($member));
        $unlimited->update(['status' => 'revoked', 'ended_reason' => 'test']);
        $this->assertTrue($projection->preview($member)->eq($end));
    }

    public function test_source_reference_is_unique_and_admins_do_not_get_legacy_grants(): void
    {
        $this->enableCommerce();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->assertNull(app(LegacyEntitlements::class)->capture($admin));
        $member = User::factory()->create();
        $this->grant($member, 'same-grant', null);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->grant($member, 'same-grant', null);
    }
}
