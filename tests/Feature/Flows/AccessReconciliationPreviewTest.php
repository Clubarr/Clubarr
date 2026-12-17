<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Access\AccessReconciliationPreview;
use App\Services\Access\LegacyAccessShadow;
use App\Services\Access\ManualAccessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessReconciliationPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_identifies_changes_but_never_authorizes_activation(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        foreach (['films', 'music'] as $name) {
            Library::create(['media_server_id' => $server->id, 'external_id' => $name, 'name' => $name]);
        }
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        $preview = app(AccessReconciliationPreview::class);
        $this->assertSame([], $preview->forMember($member->id)['accounts']);
        app(LegacyAccessShadow::class)->import($member->id);
        $result = $preview->forMember($member->id);
        $this->assertFalse($result['activation_allowed']);
        $this->assertSame('none', $result['accounts'][0]['plan']['action']);
        app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $server->id, ['music'], now()->getTimestamp(), null, 'Test', (string) Str::uuid());
        $result = $preview->forMember($member->id);
        $this->assertSame('manual_review', $result['accounts'][0]['plan']['action']);
        $this->assertSame('unverified_catalogue', $result['accounts'][0]['plan']['reason']);
        $this->assertFalse($result['activation_allowed']);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        $this->assertDatabaseCount('access_events', 2);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_preview_blocks_missing_remote_id_and_drift(): void
    {
        Http::preventStrayRequests();
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_username' => 'member', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);
        $preview = app(AccessReconciliationPreview::class);
        $this->assertSame('remote_identity_unverified', $preview->forMember($member->id)['accounts'][0]['plan']['reason']);
        $account->update(['remote_id' => '42']);
        $result = $preview->forMember($member->id);
        $this->assertContains('legacy_changed', $result['blockers']);
        $this->assertSame('comparison_blocked', $result['accounts'][0]['plan']['reason']);
        $this->artisan('clubarr:access-shadow', ['member' => $member->id, '--plan' => true])
            ->assertFailed();
        $this->assertDatabaseCount('access_events', 1);
        Http::assertNothingSent();
    }

    public function test_review_revision_changes_for_future_grants_and_cancelled_rules(): void
    {
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfSecond());
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        foreach (['films', 'music'] as $name) {
            Library::create(['media_server_id' => $server->id, 'external_id' => $name, 'name' => $name]);
        }
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);
        $preview = app(AccessReconciliationPreview::class);
        $first = $preview->forMember($member->id);
        $this->assertSame($first['revision'], $preview->forMember($member->id)['revision']);
        $this->assertFalse($first['activation_allowed']);
        $rules = app(ManualAccessRules::class);
        $id = $rules->grantFree($admin->id, $member->id, $server->id, ['music'], now()->addDay()->getTimestamp(), null, 'Future access', (string) Str::uuid());
        $future = $preview->forMember($member->id);
        $this->assertNotSame($first['revision'], $future['revision']);
        $this->assertSame('none', $future['accounts'][0]['plan']['action']);
        $rules->cancel($admin->id, $member->id, 'free_grant', $id, 'Withdraw', (string) Str::uuid());
        $cancelled = $preview->forMember($member->id);
        $this->assertNotSame($future['revision'], $cancelled['revision']);
        $this->assertNotSame($first['revision'], $cancelled['revision']);
        $account->update(['remote_id' => '43']);
        $this->assertNotSame($cancelled['revision'], $preview->forMember($member->id)['revision']);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
    }

    public function test_server_replacement_invalidates_review_even_with_same_remote_user(): void
    {
        Http::preventStrayRequests();
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);
        $preview = app(AccessReconciliationPreview::class);
        $before = $preview->forMember($member->id);
        $server->update(['url' => 'https://replacement.test']);
        $after = $preview->forMember($member->id);
        $this->assertNotSame($before['revision'], $after['revision']);
        $this->assertContains('legacy_changed', $after['blockers']);
        $this->assertSame('manual_review', $after['accounts'][0]['plan']['action']);
        Http::assertNothingSent();
    }

    public function test_preview_exposes_effective_expiry_without_changing_live_access(): void
    {
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfSecond());
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => now()->addDay()]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        Library::create(['media_server_id' => $server->id, 'external_id' => 'films', 'name' => 'Films']);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);
        $end = now()->addDays(2)->getTimestamp();
        app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $server->id, ['films'], now()->getTimestamp(), $end, 'Overlapping access', (string) Str::uuid());

        $result = app(AccessReconciliationPreview::class)->forMember($member->id);
        $this->assertSame($end, $result['accounts'][0]['comparison']['next_effective_change']['at']);
        $this->assertSame([], $result['accounts'][0]['comparison']['next_effective_change']['after']['libraries']);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        $this->assertFalse($result['activation_allowed']);
        Http::assertNothingSent();
    }
}
