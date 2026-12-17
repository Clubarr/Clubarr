<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Access\LegacyAccessShadow;
use App\Services\Access\ManualAccessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccessManualRulesTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        foreach (['films', 'music'] as $name) {
            Library::create(['media_server_id' => $server->id, 'external_id' => $name, 'name' => $name]);
        }
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);

        return [$admin, $member, $server, $account];
    }

    public function test_free_grant_is_scoped_audited_and_idempotent_without_enforcement(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        [$admin, $member, $server, $account] = $this->fixture();
        app(LegacyAccessShadow::class)->import($member->id);
        $rules = app(ManualAccessRules::class);
        $key = (string) Str::uuid();
        $start = now()->getTimestamp();
        $id = $rules->grantFree($admin->id, $member->id, $server->id, ['music'], $start, null, 'Complimentary access', $key);
        $this->assertSame($id, $rules->grantFree($admin->id, $member->id, $server->id, ['music'], $start, null, 'Complimentary access', $key));
        $this->assertDatabaseCount('access_memberships', 2);
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'price_kind' => 'free', 'status' => 'active']);
        $this->assertDatabaseHas('access_grants', ['access_membership_id' => $id, 'media_server_id' => $server->id, 'library_id' => 'music']);
        $this->assertDatabaseHas('access_events', ['user_id' => $member->id, 'source_type' => 'manual_rule', 'source_id' => $key, 'kind' => 'free_grant']);
        $this->assertFalse(app(LegacyAccessShadow::class)->compare($member->id)['ready']);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_personal_deny_is_recorded_and_changes_only_the_proposal(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        [$admin, $member, $server, $account] = $this->fixture();
        app(LegacyAccessShadow::class)->import($member->id);
        $key = (string) Str::uuid();
        $start = now()->getTimestamp();
        $rules = app(ManualAccessRules::class);
        $id = $rules->exception($admin->id, $member->id, $server->id, 'films', 'deny', $start, $start + 3600, 'Temporary restriction', $key);
        $this->assertSame($id, $rules->exception($admin->id, $member->id, $server->id, 'films', 'deny', $start, $start + 3600, 'Temporary restriction', $key));
        $this->assertDatabaseCount('access_exceptions', 1);
        $this->assertDatabaseHas('access_exceptions', ['id' => $id, 'created_by' => $admin->id, 'effect' => 'deny']);
        $result = app(LegacyAccessShadow::class)->compare($member->id);
        $this->assertFalse($result['ready']);
        $this->assertSame([], $result['accounts'][0]['resolved']['libraries']);
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_rules_reject_staff_unknown_libraries_and_members_without_import(): void
    {
        [$admin, $member, $server] = $this->fixture();
        $rules = app(ManualAccessRules::class);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $start = now()->getTimestamp();
        $attempt = fn (int $actor, array $libraries) => $rules->grantFree($actor, $member->id, $server->id, $libraries, $start, null, 'Test', (string) Str::uuid());
        $this->assertRejected(fn () => $attempt($admin->id, ['films']));
        app(LegacyAccessShadow::class)->import($member->id);
        $this->assertRejected(fn () => $attempt($staff->id, ['films']));
        $this->assertRejected(fn () => $attempt($admin->id, ['unknown']));
        $this->assertRejected(fn () => $attempt($admin->id, []));
        $this->assertDatabaseCount('access_memberships', 1);
        $this->assertDatabaseCount('access_exceptions', 0);
    }

    public function test_duplicate_request_key_cannot_change_the_payload_or_cross_members(): void
    {
        [$admin, $member, $server] = $this->fixture();
        app(LegacyAccessShadow::class)->import($member->id);
        $rules = app(ManualAccessRules::class);
        $key = (string) Str::uuid();
        $start = now()->getTimestamp();
        $rules->grantFree($admin->id, $member->id, $server->id, ['films'], $start, null, 'Test', $key);
        $this->assertRejected(fn () => $rules->grantFree($admin->id, $member->id, $server->id, null, $start, null, 'Test', $key));
        $other = User::factory()->create();
        app(LegacyAccessShadow::class)->import($other->id);
        $this->assertRejected(fn () => $rules->grantFree($admin->id, $other->id, $server->id, ['films'], $start, null, 'Test', $key));
        $this->assertSame(1, DB::table('access_events')->where('source_type', 'manual_rule')->count());
    }

    private function assertRejected(callable $attempt): void
    {
        try {
            $attempt();
            $this->fail('Invalid access proposal was accepted.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_rollback_cannot_resurrect_a_cancelled_allow_exception(): void
    {
        [$admin, $member, $server] = $this->fixture();
        app(LegacyAccessShadow::class)->import($member->id);
        $rules = app(ManualAccessRules::class);
        $id = $rules->exception($admin->id, $member->id, $server->id, 'music', 'allow', now()->getTimestamp(), null, 'Test', (string) Str::uuid());
        $rules->cancel($admin->id, $member->id, 'exception_allow', $id, 'Withdraw', (string) Str::uuid());
        $migration = require database_path('migrations/2026_12_15_230100_add_access_exception_revocation.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Rollback would reactivate revoked access exceptions.');
        $migration->down();
    }
}
