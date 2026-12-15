<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Access\AccessRenewalRules;
use App\Services\Access\LegacyAccessShadow;
use App\Services\Access\ManualAccessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccessRenewalRulesTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        Http::preventStrayRequests();
        Notification::fake();
        $this->travelTo(now()->startOfSecond());
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        foreach (['films', 'music'] as $name) {
            Library::create(['media_server_id' => $server->id, 'external_id' => $name, 'name' => $name]);
        }
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);

        return [$admin, $member, $server, $account];
    }

    public function test_free_renewal_requires_opt_in_and_is_idempotent_for_the_expected_version(): void
    {
        [$admin, $member, $server, $account] = $this->fixture();
        $start = now()->getTimestamp();
        $end = $start + 3600;
        $rules = app(ManualAccessRules::class);
        $id = $rules->grantFree($admin->id, $member->id, $server->id, ['music'], $start, $end, 'Free access', (string) Str::uuid());
        $renewals = app(AccessRenewalRules::class);
        $this->rejects(fn () => $renewals->renewDue($member->id, $id, 1));

        $version = $renewals->setOptIn($admin->id, $member->id, $id, true, 'Approved by member');
        $this->assertSame(2, $version);
        $this->rejects(fn () => $renewals->renewDue($member->id, $id, $version));
        $this->travelTo(now()->addHour());
        $this->assertSame(3, $renewals->renewDue($member->id, $id, $version));
        $this->assertSame(3, $renewals->renewDue($member->id, $id, $version));
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'starts_at' => $start, 'ends_at' => $end + 3600, 'version' => 3]);
        $this->assertDatabaseHas('access_grants', ['access_membership_id' => $id, 'media_server_id' => $server->id, 'library_id' => 'music']);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_cancelled_opt_in_rejects_stale_renewal_and_lifetime_cannot_opt_in(): void
    {
        [$admin, $member, $server] = $this->fixture();
        $start = now()->getTimestamp();
        $rules = app(ManualAccessRules::class);
        $id = $rules->grantFree($admin->id, $member->id, $server->id, ['music'], $start, $start + 3600, 'Free access', (string) Str::uuid());
        $lifetime = $rules->grantFree($admin->id, $member->id, $server->id, ['films'], $start, null, 'Lifetime', (string) Str::uuid());
        $renewals = app(AccessRenewalRules::class);
        $this->rejects(fn () => $renewals->setOptIn($admin->id, $member->id, $lifetime, true, 'Test'));
        $version = $renewals->setOptIn($admin->id, $member->id, $id, true, 'Approved');
        $renewals->setOptIn($admin->id, $member->id, $id, false, 'Cancelled');
        $this->travelTo(now()->addHour());
        $this->rejects(fn () => $renewals->renewDue($member->id, $id, $version));
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'ends_at' => $start + 3600, 'auto_renew' => false]);
    }

    public function test_trial_is_finite_single_use_and_never_automatically_renewed(): void
    {
        [$admin, $member, $server, $account] = $this->fixture();
        $start = now()->getTimestamp();
        $rules = app(ManualAccessRules::class);
        $key = (string) Str::uuid();
        $id = $rules->grantTrial($admin->id, $member->id, $server->id, ['music'], $start, $start + 3600, 'intro', 'Trial', $key);
        $this->assertSame($id, $rules->grantTrial($admin->id, $member->id, $server->id, ['music'], $start, $start + 3600, 'intro', 'Trial', $key));
        $this->rejects(fn () => $rules->grantTrial($admin->id, $member->id, $server->id, ['music'], $start, $start + 7200, 'intro', 'Another trial', (string) Str::uuid()));
        $this->rejects(fn () => app(AccessRenewalRules::class)->setOptIn($admin->id, $member->id, $id, true, 'Test'));
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'price_kind' => 'free', 'is_trial' => true, 'auto_renew' => false, 'ends_at' => $start + 3600]);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_late_renewal_does_not_backdate_and_the_duration_stays_fixed(): void
    {
        [$admin, $member, $server] = $this->fixture();
        $start = now()->getTimestamp();
        $id = app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $server->id, ['music'], $start, $start + 3600, 'Free access', (string) Str::uuid());
        $renewals = app(AccessRenewalRules::class);
        $version = $renewals->setOptIn($admin->id, $member->id, $id, true, 'Approved');
        $this->travelTo(now()->addHours(2));
        $this->assertSame(3, $renewals->renewDue($member->id, $id, $version));
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'starts_at' => $start + 7200, 'ends_at' => $start + 10800]);
        $this->travelTo(now()->addHour());
        $this->assertSame(4, $renewals->renewDue($member->id, $id, 3));
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'starts_at' => $start + 7200, 'ends_at' => $start + 14400, 'renewal_duration_seconds' => 3600]);
        Http::assertNothingSent();
    }

    public function test_cancellation_stops_renewal_and_preserves_trial_consumption(): void
    {
        [$admin, $member, $server] = $this->fixture();
        $start = now()->getTimestamp();
        $rules = app(ManualAccessRules::class);
        $id = $rules->grantFree($admin->id, $member->id, $server->id, ['music'], $start, $start + 3600, 'Free access', (string) Str::uuid());
        $renewals = app(AccessRenewalRules::class);
        $version = $renewals->setOptIn($admin->id, $member->id, $id, true, 'Approved');
        $rules->cancel($admin->id, $member->id, 'free_grant', $id, 'Cancelled', (string) Str::uuid());
        $this->travelTo(now()->addHour());
        $this->rejects(fn () => $renewals->renewDue($member->id, $id, $version));
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'status' => 'revoked', 'auto_renew' => false]);

        $trial = $rules->grantTrial($admin->id, $member->id, $server->id, ['music'], $start, $start + 7200, 'intro', 'Trial', (string) Str::uuid());
        $rules->cancel($admin->id, $member->id, 'free_grant', $trial, 'Withdraw', (string) Str::uuid());
        $this->rejects(fn () => $rules->grantTrial($admin->id, $member->id, $server->id, ['music'], $start, $start + 7200, 'intro', 'Again', (string) Str::uuid()));
        Http::assertNothingSent();
    }

    private function rejects(callable $attempt): void
    {
        try {
            $attempt();
            $this->fail('Invalid lifecycle operation was accepted.');
        } catch (ValidationException $exception) {
            $this->assertTrue(true);
        }
    }
}
