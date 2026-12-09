<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Security\CheckoutAbuse;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutAbuseTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_rate_limit_is_per_member_and_records_repeated_denials(): void
    {
        $member = User::factory()->create();
        $guard = app(CheckoutAbuse::class);
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($guard->allow($member, '192.0.2.1'));
        }
        $this->assertFalse($guard->allow($member, '192.0.2.2'));
        $this->assertFalse($guard->allow($member, '192.0.2.3'));
        $this->assertFalse($guard->allow($member, '192.0.2.4'));
        $this->assertDatabaseHas('security_events', ['user_id' => $member->id, 'rule' => 'commerce_checkout_abuse', 'status' => SecurityEvent::OPEN]);
        $this->assertDatabaseCount('security_events', 1);
        $this->assertTrue($guard->allow(User::factory()->create(), '192.0.2.1'));
        $this->travel(61)->seconds();
        $this->assertTrue($guard->allow($member, '192.0.2.1'));
    }

    public function test_shared_ip_is_limited_across_different_members(): void
    {
        $guard = app(CheckoutAbuse::class);
        for ($i = 0; $i < 20; $i++) {
            $this->assertTrue($guard->allow(User::factory()->create(), '192.0.2.99'));
        }
        $this->assertFalse($guard->allow(User::factory()->create(), '192.0.2.99'));
        $this->assertTrue($guard->allow(User::factory()->create(), '192.0.2.100'));
    }
}
