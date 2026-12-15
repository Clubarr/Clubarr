<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Access\LegacyAccessShadow;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessManualAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::preventStrayRequests();
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        foreach (['films', 'music'] as $name) {
            Library::create(['media_server_id' => $server->id, 'external_id' => $name, 'name' => $name]);
        }
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);

        return [$admin, $member, $server, $account];
    }

    public function test_admin_can_create_and_cancel_a_free_proposal_without_changing_live_access(): void
    {
        [$admin, $member, $server, $account] = $this->fixture();
        app(LegacyAccessShadow::class)->import($member->id);
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->studio($url, 'AdminMember')
            ->assertJsonPath('props.accessShadow.rules', [])
            ->assertJsonPath('props.accessShadow.targets.0.id', $server->id);
        $payload = ['key' => (string) Str::uuid(), 'kind' => 'free_grant', 'server' => $server->id, 'scope' => 'library',
            'library' => 'music', 'start' => now()->getTimestamp(), 'end' => null, 'reason' => 'Complimentary access'];
        $this->post($url.'/access-proposals', $payload)->assertSessionHasNoErrors()->assertRedirect($url);
        $this->post($url.'/access-proposals', $payload)->assertSessionHasNoErrors()->assertRedirect($url);
        $id = (int) DB::table('access_memberships')->where('source_type', 'manual')->sole()->id;
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accessShadow.rules.0.id', $id)
            ->assertJsonPath('props.accessShadow.rules.0.kind', 'free_grant')
            ->assertJsonPath('props.accessShadow.ready', false);

        $cancel = ['key' => (string) Str::uuid(), 'kind' => 'free_grant', 'record' => $id, 'reason' => 'Cancelled proposal'];
        $this->post($url.'/access-proposals/cancel', $cancel)->assertSessionHasNoErrors()->assertRedirect($url);
        $this->post($url.'/access-proposals/cancel', $cancel)->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertDatabaseHas('access_memberships', ['id' => $id, 'status' => 'revoked']);
        $this->assertDatabaseCount('access_events', 3);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accessShadow.rules.0.cancelled', true)
            ->assertJsonPath('props.accessShadow.ready', true);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_exception_cancellation_restores_base_scope_and_cannot_cross_members(): void
    {
        [$admin, $member, $server, $account] = $this->fixture();
        $other = User::factory()->create();
        app(LegacyAccessShadow::class)->import($member->id);
        app(LegacyAccessShadow::class)->import($other->id);
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->post($url.'/access-proposals', [
            'key' => (string) Str::uuid(), 'kind' => 'exception_deny', 'server' => $server->id, 'scope' => 'library',
            'library' => 'films', 'start' => now()->getTimestamp(), 'reason' => 'Temporary restriction',
        ])->assertSessionHasNoErrors()->assertRedirect($url);
        $id = (int) DB::table('access_exceptions')->sole()->id;
        $cancel = ['key' => (string) Str::uuid(), 'kind' => 'exception_deny', 'record' => $id, 'reason' => 'Withdraw'];
        $this->post('/admin/users/'.$other->id.'/account/access-proposals/cancel', $cancel)->assertSessionHasErrors('access');
        $this->assertFalse(app(LegacyAccessShadow::class)->compare($member->id)['ready']);
        $this->post($url.'/access-proposals/cancel', $cancel)->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('access_exceptions')->where('id', $id)->value('revoked_at'));
        $this->assertTrue(app(LegacyAccessShadow::class)->compare($member->id)['ready']);
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_unimported_members_and_staff_cannot_create_proposals_and_scope_must_be_explicit(): void
    {
        [$admin, $member, $server] = $this->fixture();
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $url = '/admin/users/'.$member->id.'/account/access-proposals';
        $payload = ['key' => (string) Str::uuid(), 'kind' => 'free_grant', 'server' => $server->id, 'scope' => 'all',
            'start' => now()->getTimestamp(), 'reason' => 'Test'];
        $this->actingAs($admin)->post($url, $payload)->assertSessionHasErrors('access');
        app(LegacyAccessShadow::class)->import($member->id);
        $this->actingAs($staff)->post($url, $payload)->assertForbidden();
        $this->actingAs($member)->post($url, $payload)->assertForbidden();
        $this->actingAs($admin)->post($url, array_diff_key($payload, ['scope' => true]))->assertSessionHasErrors('scope');
        $this->post($url, array_replace($payload, ['scope' => 'library']))->assertSessionHasErrors('library');
        $this->assertDatabaseCount('access_memberships', 1);
    }
}
