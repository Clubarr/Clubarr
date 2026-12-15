<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Access\AccessReconciliationPreview;
use App\Services\Access\AccessTransitionState;
use App\Services\Access\LegacyAccessShadow;
use App\Services\Access\ManualAccessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccessTransitionStateTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, MediaServer, ServerAccount} */
    private function imported(): array
    {
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfSecond());
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        foreach (['films', 'music'] as $name) {
            Library::create(['media_server_id' => $server->id, 'external_id' => $name, 'name' => $name]);
        }
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);

        return [$member, $server, $account];
    }

    public function test_checkpoint_is_explicit_idempotent_and_does_not_claim_applied_rights(): void
    {
        [$member, $server, $account] = $this->imported();
        $revision = app(AccessReconciliationPreview::class)->forMember($member->id)['revision'];
        $this->assertDatabaseCount('access_member_states', 0);
        $this->assertDatabaseCount('access_account_states', 0);

        $states = app(AccessTransitionState::class);
        $first = $states->checkpoint($member->id, $revision);
        $this->assertSame($first, $states->checkpoint($member->id, $revision));
        $this->assertSame(1, $first['version']);
        $this->assertSame('legacy', $first['authority']);
        $this->assertFalse($first['activation_allowed']);
        $this->assertDatabaseHas('access_member_states', ['user_id' => $member->id, 'authority' => 'legacy', 'revision' => $revision, 'version' => 1]);
        $this->assertDatabaseHas('access_account_states', ['server_account_id' => $account->id, 'desired_version' => 1, 'applied_version' => null]);
        $scope = DB::table('access_account_states')->where('server_account_id', $account->id)->value('desired_scope');
        $this->assertSame(['all' => false, 'libraries' => ['films'], 'excluded' => []], json_decode((string) $scope, true));
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
    }

    public function test_stale_review_cannot_overwrite_checkpoint_but_a_fresh_matching_review_can(): void
    {
        [$member, $server, $account] = $this->imported();
        $preview = app(AccessReconciliationPreview::class);
        $states = app(AccessTransitionState::class);
        $revision = $preview->forMember($member->id)['revision'];
        $states->checkpoint($member->id, $revision);

        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        app(ManualAccessRules::class)->grantFree($admin->id, $member->id, $server->id, ['music'], now()->addDay()->getTimestamp(), null, 'Future access', (string) Str::uuid());
        try {
            $states->checkpoint($member->id, $revision);
            $this->fail('Stale checkpoint was accepted.');
        } catch (ValidationException $exception) {
            $this->assertDatabaseHas('access_member_states', ['user_id' => $member->id, 'revision' => $revision, 'version' => 1]);
        }
        $fresh = $preview->forMember($member->id)['revision'];
        $this->assertNotSame($revision, $fresh);
        $this->assertSame(2, $states->checkpoint($member->id, $fresh)['version']);
        $this->assertDatabaseHas('access_account_states', ['server_account_id' => $account->id, 'desired_version' => 2, 'applied_version' => null]);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
    }

    public function test_blocked_assessment_cannot_create_a_checkpoint(): void
    {
        [$member, $server, $account] = $this->imported();
        $server->update(['url' => 'https://replacement.test']);
        $revision = app(AccessReconciliationPreview::class)->forMember($member->id)['revision'];

        try {
            app(AccessTransitionState::class)->checkpoint($member->id, $revision);
            $this->fail('Blocked checkpoint was accepted.');
        } catch (ValidationException $exception) {
            $this->assertDatabaseCount('access_member_states', 0);
            $this->assertDatabaseCount('access_account_states', 0);
        }
        Http::assertNothingSent();
    }

    public function test_checkpoint_is_never_an_authority_switch(): void
    {
        [$member, $server, $account] = $this->imported();
        $revision = app(AccessReconciliationPreview::class)->forMember($member->id)['revision'];
        $this->artisan('clubarr:access-shadow', ['member' => $member->id, '--checkpoint' => $revision])->assertSuccessful();
        $this->assertDatabaseHas('access_member_states', ['user_id' => $member->id, 'authority' => 'legacy']);
        $this->assertDatabaseHas('access_account_states', ['server_account_id' => $account->id, 'applied_version' => null]);
        Http::assertNothingSent();
    }
}
