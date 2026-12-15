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
}
