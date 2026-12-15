<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Access\AccessReconciliationPreview;
use App\Services\Access\LegacyAccessShadow;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessShadowPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_import_from_the_member_page_without_access_changes(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::preventStrayRequests();
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        Library::create(['media_server_id' => $server->id, 'external_id' => 'films', 'name' => 'Films']);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->studio($url, 'AdminMember')->assertJsonPath('props.accessShadow.imported', false)
            ->assertJsonPath('props.accessShadow.importUrl', route('filament.admin.studio.members.access-proposals.import', $member));
        $this->assertDatabaseCount('access_memberships', 0);

        $import = route('filament.admin.studio.members.access-proposals.import', $member);
        $this->post($import)->assertRedirect($url);
        $this->post($import)->assertRedirect($url);
        $this->assertDatabaseCount('access_memberships', 1);
        $this->studio($url, 'AdminMember')
            ->assertJsonPath('props.accessShadow.canCheckpoint', true)
            ->assertJsonPath('props.accessShadow.engineEnabled', false)
            ->assertJsonPath('props.accessShadow.imported', true)
            ->assertJsonPath('props.accessShadow.ready', true)
            ->assertJsonPath('props.accessShadow.accounts.0.name', 'Home')
            ->assertJsonPath('props.accessShadow.accounts.0.legacy.libraries.0', 'Films (films)')
            ->assertJsonPath('props.accessShadow.accounts.0.resolved.libraries.0', 'Films (films)')
            ->assertJsonPath('props.accessShadow.accounts.0.matches', true);

        $review = app(AccessReconciliationPreview::class)->forMember($member->id);
        $checkpoint = route('filament.admin.studio.members.access-proposals.checkpoint', $member);
        $activate = route('filament.admin.studio.members.access-proposals.activate', $member);
        $this->post($checkpoint, ['revision' => str_repeat('0', 64)])->assertSessionHasErrors('access');
        $this->post($checkpoint, ['revision' => $review['revision']])->assertRedirect($url);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accessShadow.checkpointReady', true)
            ->assertJsonPath('props.accessShadow.canActivate', false);
        $this->post($activate, ['revision' => $review['revision'], 'confirmed' => true, 'pins' => [$server->id => 'known-id']])->assertSessionHasErrors('access');
        $this->assertDatabaseHas('access_member_states', ['user_id' => $member->id, 'authority' => 'legacy']);

        $account->update(['library_ids' => ['removed']]);
        $this->studio($url, 'AdminMember')
            ->assertJsonPath('props.accessShadow.ready', false)
            ->assertJsonPath('props.accessShadow.accounts.0.matches', false);
        $this->assertSame(['removed'], $account->fresh()->library_ids);
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);
        $this->assertSame(1, DB::table('access_events')->count());
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_staff_and_admin_targets_do_not_receive_experimental_preview(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::fake();
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $member = User::factory()->create();
        app(LegacyAccessShadow::class)->import($member->id);

        $this->actingAs($staff)->studio('/admin/users/'.$member->id.'/account', 'AdminMember')->assertJsonPath('props.accessShadow', null);
        $this->post(route('filament.admin.studio.members.access-proposals.import', $member))->assertForbidden();
        $this->actingAs($admin)->studio('/admin/users/'.$staff->id.'/account', 'AdminMember')->assertJsonPath('props.accessShadow', null);
        $this->post(route('filament.admin.studio.members.access-proposals.import', $staff))->assertForbidden();
        Http::assertNothingSent();
    }
    public function test_admin_can_create_trial_and_control_free_renewal_in_shadow_mode(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::preventStrayRequests();
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => null]);
        $member = User::factory()->create();
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        Library::create(['media_server_id' => $server->id, 'external_id' => 'films', 'name' => 'Films']);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        app(LegacyAccessShadow::class)->import($member->id);
        $url = route('filament.admin.studio.members.detail', $member);
        $store = route('filament.admin.studio.members.access-proposals', $member);
        $renew = route('filament.admin.studio.members.access-proposals.renewal', $member);
        $start = now()->getTimestamp();
        $payload = ['key' => (string) Str::uuid(), 'kind' => 'trial', 'server' => $server->id, 'scope' => 'library', 'library' => 'films', 'start' => $start, 'end' => $start + 3600, 'offer' => 'welcome', 'reason' => 'Test trial'];
        $this->actingAs($admin)->post($store, $payload)->assertRedirect($url);
        $trial = DB::table('access_memberships')->where('user_id', $member->id)->where('source_type', 'trial')->first();
        $this->assertNotNull($trial);
        $this->post($store, array_replace($payload, ['key' => (string) Str::uuid()]))->assertSessionHasErrors('access');
        $this->post($store, array_replace($payload, ['key' => (string) Str::uuid(), 'offer' => 'second', 'end' => null]))->assertSessionHasErrors('end');
        $this->post($store, array_replace($payload, ['key' => (string) Str::uuid(), 'kind' => 'free_grant', 'reason' => 'Free period']))->assertRedirect($url);
        $free = DB::table('access_memberships')->where('user_id', $member->id)->where('source_type', 'manual')->first();
        $this->assertNotNull($free);
        $choice = ['membership' => $free->id, 'version' => $free->version, 'enabled' => true, 'reason' => 'Member agreed'];
        $this->post($renew, array_replace($choice, ['membership' => $trial->id, 'version' => $trial->version]))->assertSessionHasErrors('access');
        $this->post($renew, $choice)->assertRedirect($url);
        $this->assertDatabaseHas('access_memberships', ['id' => $free->id, 'auto_renew' => true]);
        $this->post($renew, array_replace($choice, ['enabled' => false]))->assertStatus(409);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accessShadow.rules.0.autoRenew', true)
            ->assertJsonPath('props.accessShadow.rules.1.isTrial', true);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
    }

}
