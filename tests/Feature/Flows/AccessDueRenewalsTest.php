<?php

namespace Tests\Feature\Flows;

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
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessDueRenewalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bounded_due_scan_and_processing_recheck_versions_without_remote_writes(): void
    {
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfSecond());
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        Library::create(['media_server_id' => $server->id, 'external_id' => 'films', 'name' => 'Films']);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);
        $rules = app(ManualAccessRules::class);
        $renewals = app(AccessRenewalRules::class);
        $start = now()->getTimestamp();
        $first = $rules->grantFree($admin->id, $member->id, $server->id, ['films'], $start, $start + 60, 'First', (string) Str::uuid());
        $second = $rules->grantFree($admin->id, $member->id, $server->id, ['films'], $start, $start + 60, 'Second', (string) Str::uuid());
        $rules->grantFree($admin->id, $member->id, $server->id, ['films'], $start, $start + 60, 'No opt-in', (string) Str::uuid());
        $renewals->setOptIn($admin->id, $member->id, $first, true, 'Consent');
        $renewals->setOptIn($admin->id, $member->id, $second, true, 'Consent');
        $this->assertSame([], $renewals->dueCandidates($start));
        $this->travelTo(now()->addMinute());
        $at = now()->getTimestamp();
        $batch = $renewals->dueCandidates($at, 0, 1);
        $this->assertSame([['member_id' => $member->id, 'membership_id' => $first, 'version' => 2, 'due_at' => $at]], $batch);
        $remaining = $renewals->dueCandidates($at, $first, 1);
        $this->assertSame($second, $remaining[0]['membership_id']);
        $this->artisan('clubarr:access-renewals', ['--limit' => 1])->assertSuccessful();
        $this->assertDatabaseHas('access_memberships', ['id' => $first, 'version' => 2]);
        $renewals->setOptIn($admin->id, $member->id, $first, false, 'Withdraw consent');
        $result = $renewals->processCandidates($batch);
        $this->assertSame('skipped', $result[0]['status']);
        $this->assertSame('recorded', $renewals->processCandidates($remaining)[0]['status']);
        $this->assertSame('recorded', $renewals->processCandidates($remaining)[0]['status']);
        $this->assertSame(1, DB::table('access_events')->where('source_type', 'free_renewal')->count());
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
    }
}
