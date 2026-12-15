<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Access\LegacyAccessShadow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccessShadowTest extends TestCase
{
    use RefreshDatabase;

    private function account(User $member, string $host, ?array $libraries, bool $known = true): ServerAccount
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => $host, 'url' => 'http://'.$host, 'api_key' => 'k']);

        return ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id, 'remote_id' => 'member', 'remote_username' => 'member', 'status' => AccountStatus::Active, 'library_ids' => $libraries, 'library_access_known' => $known]);
    }

    public function test_import_is_explicit_idempotent_and_never_changes_legacy_access(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $member = User::factory()->create(['access_expires_at' => now()->addDay()]);
        $first = $this->account($member, 'one.local', ['movies', 'music']);
        $second = $this->account($member, 'two.local', null);
        $shadow = app(LegacyAccessShadow::class);
        $this->assertFalse($shadow->compare($member->id)['ready']);
        $this->assertDatabaseCount('access_memberships', 0);
        $id = $shadow->import($member->id);
        $this->assertSame($id, $shadow->import($member->id));
        $this->assertDatabaseCount('access_memberships', 1);
        $this->assertDatabaseCount('access_grants', 3);
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'price_kind' => 'unknown']);
        $this->assertTrue($shadow->compare($member->id)['ready']);
        $this->assertTrue($member->fresh()->hasActiveAccess());
        $this->assertSame(['movies', 'music'], $first->fresh()->library_ids);
        $this->assertSame(AccountStatus::Active, $second->fresh()->status);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_unknown_scope_and_legacy_drift_block_readiness_without_overwriting_snapshot(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $member = User::factory()->create(['access_expires_at' => null]);
        $account = $this->account($member, 'unknown.local', null, false);
        $shadow = app(LegacyAccessShadow::class);
        $id = $shadow->import($member->id);
        $this->assertFalse($shadow->compare($member->id)['ready']);
        $this->assertDatabaseCount('access_grants', 0);
        $snapshot = DB::table('access_memberships')->where('id', $id)->value('legacy_snapshot');
        $account->update(['library_access_known' => true]);
        $this->assertSame($id, $shadow->import($member->id));
        $this->assertSame($snapshot, DB::table('access_memberships')->where('id', $id)->value('legacy_snapshot'));
        $this->assertFalse($shadow->compare($member->id)['ready']);
        $this->assertDatabaseCount('access_grants', 0);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_paid_and_free_grants_and_exceptions_are_compared_without_enforcement(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $member = User::factory()->create(['access_expires_at' => null]);
        $account = $this->account($member, 'paid.local', ['movies']);
        $shadow = app(LegacyAccessShadow::class);
        $shadow->import($member->id);
        $at = now()->getTimestamp();
        foreach (['free', 'paid'] as $kind) {
            $id = DB::table('access_memberships')->insertGetId([
                'user_id' => $member->id, 'source_type' => 'test', 'source_id' => $kind, 'price_kind' => $kind,
                'status' => 'active', 'starts_at' => $at - 1, 'ends_at' => $kind === 'paid' ? null : $at + 3600,
            ]);
            DB::table('access_grants')->insert([
                'access_membership_id' => $id, 'media_server_id' => $account->media_server_id,
                'library_id' => 'music', 'scope_key' => hash('sha256', 'library:music'),
            ]);
        }
        $this->assertFalse($shadow->compare($member->id)['ready']);
        DB::table('access_exceptions')->insert([
            'user_id' => $member->id, 'media_server_id' => $account->media_server_id,
            'library_id' => 'music', 'effect' => 'deny', 'reason' => 'Test exception', 'starts_at' => $at - 1,
        ]);
        $this->assertTrue($shadow->compare($member->id)['ready']);
        $this->assertSame(['movies'], $account->fresh()->library_ids);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_additive_migration_preserves_existing_member_and_server_account(): void
    {
        $member = User::factory()->create(['access_expires_at' => now()->addDay()]);
        $account = $this->account($member, 'upgrade.local', ['movies']);
        $beforeMember = $member->fresh()->getAttributes();
        $beforeAccount = $account->fresh()->getAttributes();

        $migration = require database_path('migrations/2026_12_15_230000_create_access_engine_tables.php');
        $revocation = require database_path('migrations/2026_12_15_230100_add_access_exception_revocation.php');
        $revocation->down();
        $migration->down();
        $migration->up();
        $revocation->up();

        $this->assertSame($beforeMember, $member->fresh()->getAttributes());
        $this->assertSame($beforeAccount, $account->fresh()->getAttributes());
        $this->assertDatabaseCount('access_memberships', 0);
        $this->assertTrue($member->fresh()->hasActiveAccess());
    }

    public function test_cli_comparison_requires_explicit_import(): void
    {
        $member = User::factory()->create(['access_expires_at' => null]);
        $this->account($member, 'cli.local', null);
        $this->artisan('clubarr:access-shadow', ['member' => $member->id])->assertFailed();
        $this->assertDatabaseCount('access_memberships', 0);
        $this->artisan('clubarr:access-shadow', ['member' => $member->id, '--import' => true])->assertSuccessful();
        $this->assertDatabaseCount('access_memberships', 1);
    }

    public function test_legacy_suspension_and_pending_accounts_block_transition(): void
    {
        $member = User::factory()->create(['disabled_at' => now()]);
        $account = $this->account($member, 'pending.local', null);
        $account->update(['status' => AccountStatus::Pending]);
        $shadow = app(LegacyAccessShadow::class);
        $shadow->import($member->id);
        $this->assertFalse($shadow->compare($member->id)['ready']);
        $this->assertDatabaseCount('access_grants', 0);
        $this->assertSame(AccountStatus::Pending, $account->fresh()->status);
    }

    public function test_invalid_library_items_cannot_be_imported_as_all_libraries(): void
    {
        $member = User::factory()->create(['access_expires_at' => null]);
        $account = $this->account($member, 'invalid.local', ['movies', null]);
        $shadow = app(LegacyAccessShadow::class);
        $shadow->import($member->id);
        $this->assertDatabaseCount('access_grants', 0);
        $this->assertContains('unknown_account_scope', $shadow->compare($member->id)['blockers']);
        $this->assertSame(['movies', null], $account->fresh()->library_ids);
    }
}
