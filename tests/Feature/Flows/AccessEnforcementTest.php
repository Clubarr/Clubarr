<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Access\AccessEnforcement;
use App\Services\Access\AccessReconciliationPreview;
use App\Services\Access\AccessRenewalRules;
use App\Services\Access\AccessTransitionState;
use App\Services\Access\LegacyAccessShadow;
use App\Services\Access\ManualAccessRules;
use App\Services\AccessManager;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccessEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private array $policy = ['IsDisabled' => false, 'IsAdministrator' => false, 'EnableAllFolders' => false, 'EnabledFolders' => ['a']];

    private string $system = 'home';

    private int $writes = 0;

    private bool $ignore = false;

    private bool $offline = false;

    private bool $secondDisabled = false;

    private ?int $overlap = null;

    private function fixture(bool $timed = false, bool $second = false): array
    {
        $this->travelTo(now()->startOfSecond());
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (str_starts_with($request->url(), 'https://other.test/')) {
                if ($this->offline) {
                    return Http::response(null, 403);
                }
                if ($request->method() === 'POST') {
                    $this->secondDisabled = $request['IsDisabled'];

                    return Http::response(null, 204);
                }

                return match (parse_url($request->url(), PHP_URL_PATH)) {
                    '/System/Info' => Http::response(['Id' => 'other']),
                    '/Library/MediaFolders' => Http::response(['Items' => [['Id' => 'a']]]),
                    '/Users/v' => Http::response(['Id' => 'v', 'Policy' => ['IsDisabled' => $this->secondDisabled] + $this->policy]),
                    default => Http::response(null, 500),
                };
            }
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/Users/u/Policy')) {
                $this->writes++;
                if ($this->overlap !== null) {
                    $connection = DB::getDefaultConnection();
                    try {
                        if ($connection === 'access_primary') {
                            DB::setDefaultConnection('access_worker');
                        }
                        $this->assertFalse($this->runVersion($this->overlap));
                    } finally {
                        DB::setDefaultConnection($connection);
                    }
                }
                if (! $this->ignore) {
                    $this->policy = $request->data();
                }

                return Http::response(null, 204);
            }

            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/System/Info' => Http::response(['Id' => $this->system]),
                '/Library/MediaFolders' => Http::response(['Items' => [['Id' => 'a'], ['Id' => 'b']]]),
                '/Users/u' => Http::response(['Id' => 'u', 'Policy' => $this->policy]),
                default => Http::response(null, 500),
            };
        });
        $member = User::factory()->create(['access_expires_at' => $timed ? now()->addMinute() : null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        foreach (['a', 'b'] as $name) {
            Library::create(['media_server_id' => $server->id, 'external_id' => $name, 'name' => $name]);
        }
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'u', 'status' => AccountStatus::Active, 'library_ids' => ['a']]);
        $pins = [$server->id => 'home'];
        if ($second) {
            $other = MediaServer::create(['name' => 'Other', 'type' => ServerType::Jellyfin, 'url' => 'https://other.test', 'api_key' => 'secret']);
            Library::create(['media_server_id' => $other->id, 'external_id' => 'a', 'name' => 'a']);
            $member->serverAccounts()->create(['media_server_id' => $other->id, 'remote_id' => 'v', 'status' => AccountStatus::Active, 'library_ids' => ['a']]);
            $pins[$other->id] = 'other';
        }
        app(LegacyAccessShadow::class)->import($member->id);
        $revision = app(AccessReconciliationPreview::class)->forMember($member->id)['revision'];
        app(AccessTransitionState::class)->checkpoint($member->id, $revision);

        return [$member, $account, $revision, $pins];
    }

    private function runVersion(int $id, ?int $version = null): bool
    {
        return app(AccessEnforcement::class)->run($id, $version ?? (int) DB::table('access_member_states')->where('user_id', $id)->value('version'));
    }

    public function test_populated_upgrade_second_worker_and_restoring_a_quiesced_sqlite_backup(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Exercises a file-based SQLite backup.');
        }
        $original = DB::getDefaultConnection();
        $path = tempnam(sys_get_temp_dir(), 'clubarr-access-');
        $backup = $path.'.backup';
        $settings = ['driver' => 'sqlite', 'database' => $path, 'foreign_key_constraints' => true];
        config(['database.connections.access_primary' => $settings, 'database.connections.access_worker' => $settings]);
        try {
            DB::setDefaultConnection('access_primary');
            $this->artisan('migrate', ['--database' => 'access_primary', '--force' => true])->assertSuccessful();
            [$member, $account, $revision, $pins] = $this->fixture(true);
            $migration = require database_path('migrations/2026_12_16_000100_add_access_dispatch_state.php');
            $migration->down();
            $this->assertSame(['a'], $account->fresh()->library_ids);
            DB::purge('access_primary');
            $this->assertTrue(copy($path, $backup));
            $migration->up();
            config(['clubarr.access_engine' => true]);
            app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
            $this->overlap = $member->id;
            $this->travel(60)->seconds();
            $this->assertTrue($this->runVersion($member->id));
            $this->assertSame(1, $this->writes);
            DB::purge('access_primary');
            DB::purge('access_worker');
            $this->assertTrue(copy($backup, $path));
            $migration->up();
            $this->assertDatabaseHas('access_member_states', ['authority' => 'legacy', 'revision' => $revision]);
            $this->assertSame(AccountStatus::Active, $account->fresh()->status);
            $this->assertSame(['a'], $account->fresh()->library_ids);
            $this->assertTrue($this->policy['IsDisabled']);
        } finally {
            DB::setDefaultConnection($original);
            DB::purge('access_primary');
            DB::purge('access_worker');
            foreach ([$path, $backup] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public function test_default_off_and_verified_rollback_preserve_the_snapshot(): void
    {
        [$member, $account, $revision, $pins] = $this->fixture();
        $backup = DB::table('access_memberships')->value('legacy_snapshot');
        $states = app(AccessTransitionState::class);
        try {
            $states->activate($member->id, $revision, $pins);
            $this->fail('Activation must be explicit.');
        } catch (ValidationException) {
            Http::assertNothingSent();
        }
        config(['clubarr.access_engine' => true]);
        $states->activate($member->id, $revision, $pins);
        $states->activate($member->id, $revision, $pins, true);
        $this->assertDatabaseHas('access_member_states', ['authority' => 'legacy']);
        $this->assertSame($backup, DB::table('access_memberships')->value('legacy_snapshot'));
        $this->assertSame(['a'], $account->fresh()->library_ids);
        $this->assertSame(0, $this->writes);
    }

    public function test_overlapping_delivery_expiry_and_manual_hold(): void
    {
        [$member, $account, $revision, $pins] = $this->fixture(true);
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        $this->travel(60)->seconds();
        $this->artisan('clubarr:check-access')->assertSuccessful();
        $this->assertSame(0, $this->writes);
        $this->overlap = $member->id;
        $this->assertTrue($this->runVersion($member->id, 2));
        $this->assertFalse($this->runVersion($member->id, 2));
        $this->assertSame(1, $this->writes);
        $this->assertTrue($this->policy['IsDisabled']);
        $this->assertSame(AccountStatus::Disabled, $account->fresh()->status);
        $this->assertDatabaseCount('member_notices', 1);
        app(AccessManager::class)->disableOne($account->fresh(), 'manual');
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $account->media_server_id, ['a'], now()->timestamp, null, 'Restore', (string) Str::uuid());
        $this->assertTrue($this->runVersion($member->id));
        $this->assertTrue($this->policy['IsDisabled']);
        $this->assertSame(1, $this->writes);
    }

    public function test_identity_drift_failed_postcondition_retry_and_lifetime_overlap(): void
    {
        [$member, $account, $revision, $pins] = $this->fixture();
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $account->media_server_id, ['b'], now()->timestamp, now()->addHour()->timestamp, 'Extra', (string) Str::uuid());
        $this->system = 'wrong';
        $this->assertFalse($this->runVersion($member->id));
        $this->assertSame(0, $this->writes);
        $this->system = 'home';
        $this->ignore = true;
        $this->travel(2)->minutes();
        $this->assertFalse($this->runVersion($member->id));
        $this->assertSame(['a'], $account->fresh()->library_ids);
        $this->assertDatabaseCount('member_notices', 0);
        $this->ignore = false;
        $this->travel(4)->minutes();
        $this->assertTrue($this->runVersion($member->id));
        $this->assertSame(['a', 'b'], $account->fresh()->library_ids);
        $this->travel(1)->hours();
        $this->artisan('clubarr:access-dispatch')->assertSuccessful();
        $this->assertSame(['a'], $this->policy['EnabledFolders']);
        $this->assertFalse($this->policy['IsDisabled']);
        $this->assertDatabaseCount('member_notices', 1);
    }

    public function test_stale_recovery_fences_the_abandoned_version_and_schedules_the_next_boundary(): void
    {
        [$member, , $revision, $pins] = $this->fixture(true);
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        DB::table('access_member_states')->where('user_id', $member->id)->update(['claimed_at' => now()->subHour()->timestamp]);
        $this->assertFalse($this->runVersion($member->id, 2));
        $this->artisan('clubarr:access-dispatch', ['operation' => 'retry', 'member' => $member->id, '--recover' => 2])->assertSuccessful();
        $this->assertDatabaseHas('access_member_states', ['version' => 4, 'claimed_at' => null, 'due_at' => now()->addMinute()->timestamp]);
        $this->assertFalse($this->runVersion($member->id, 2));
        $this->assertSame(0, $this->writes);
    }

    public function test_shadow_forms_and_old_live_versions_cannot_write_after_activation(): void
    {
        [$member, $account, $revision, $pins] = $this->fixture();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $url = '/admin/users/'.$member->id.'/account/access-proposals';
        $data = ['key' => (string) Str::uuid(), 'kind' => 'free_grant', 'server' => $account->media_server_id,
            'scope' => 'library', 'library' => 'b', 'start' => now()->timestamp, 'reason' => 'Add b'];
        $this->actingAs($admin)->post($url, $data)->assertStatus(409);
        $this->post($url, $data + ['liveVersion' => 1])->assertStatus(409);
        $this->assertDatabaseCount('access_grants', 1);
        $this->post($url, $data + ['liveVersion' => 2])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('access_grants', 2);
        $this->assertFalse($this->runVersion($member->id, 2));
        $this->assertSame(0, $this->writes);
    }

    public function test_server_failure_retries_only_the_unconfirmed_change(): void
    {
        [$member, , $revision, $pins] = $this->fixture(true, true);
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        $this->offline = true;
        $this->travel(60)->seconds();
        $this->assertFalse($this->runVersion($member->id));
        $this->assertTrue($this->policy['IsDisabled']);
        $this->assertFalse($this->secondDisabled);
        $this->assertDatabaseCount('member_notices', 1);
        $this->offline = false;
        $this->travel(2)->minutes();
        $this->assertTrue($this->runVersion($member->id));
        $this->assertTrue($this->secondDisabled);
        $this->assertSame(1, $this->writes);
        $this->assertDatabaseCount('member_notices', 2);
    }

    public function test_scoped_reopening_uses_one_verified_policy_and_never_grants_all(): void
    {
        [$member, $account, $revision, $pins] = $this->fixture(true);
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        $this->travel(60)->seconds();
        $this->assertTrue($this->runVersion($member->id));
        $this->assertTrue($this->policy['IsDisabled']);
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $account->media_server_id, ['b'], now()->timestamp, null, 'New scope', (string) Str::uuid());
        $this->assertTrue($this->runVersion($member->id));
        $this->assertFalse($this->policy['IsDisabled']);
        $this->assertFalse($this->policy['EnableAllFolders']);
        $this->assertSame(['b'], $this->policy['EnabledFolders']);
        $this->assertSame(2, $this->writes);
        $this->assertTrue($member->fresh()->hasActiveAccess());
    }

    public function test_out_of_band_manual_closure_and_legacy_writes_cannot_be_overridden(): void
    {
        [$member, $account, $revision, $pins] = $this->fixture();
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        $this->policy['IsDisabled'] = true;
        $this->assertFalse($this->runVersion($member->id));
        $this->assertSame(0, $this->writes);
        $this->expectException(ValidationException::class);
        app(AccessManager::class)->changeLibraries($account, null);
    }

    public function test_consent_renews_before_expiry_and_schema_rollback_is_guarded(): void
    {
        [$member, $account, $revision, $pins] = $this->fixture(true);
        config(['clubarr.access_engine' => true]);
        app(AccessTransitionState::class)->activate($member->id, $revision, $pins);
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $id = app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $account->media_server_id, ['a'], now()->timestamp, now()->addMinute()->timestamp, 'Extra', (string) Str::uuid());
        app(AccessRenewalRules::class)->setOptIn($admin->id, $member->id, $id, true, 'Consent');
        $this->travel(60)->seconds();
        $this->assertTrue($this->runVersion($member->id));
        $this->assertSame(0, $this->writes);
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'ends_at' => now()->addMinute()->timestamp]);
        $migration = require database_path('migrations/2026_12_16_000100_add_access_dispatch_state.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Return managed accounts');
        $migration->down();
    }
}
