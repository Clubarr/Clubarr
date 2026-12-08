<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberAccessManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_library_scope_distinguishes_unknown_all_and_missing_selections(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        Library::create(['media_server_id' => $server->id, 'external_id' => 'films', 'name' => 'Films']);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active]);
        Http::fake();
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->studio($url, 'AdminMember')
            ->assertJsonPath('props.accounts.0.libraryScope', 'unknown')
            ->assertJsonPath('props.accounts.0.libraryEditMode', 'remote');
        $account->update(['library_access_known' => true]);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.0.libraryScope', 'all');
        $account->update(['library_ids' => ['films', 'removed']]);
        $this->studio($url, 'AdminMember')
            ->assertJsonPath('props.accounts.0.libraryScope', 'restricted')
            ->assertJsonPath('props.accounts.0.missingLibraryCount', 1)
            ->assertJsonPath('props.accounts.0.catalogueCount', 1);
        Http::assertNothingSent();
    }

    public function test_disabled_server_refuses_library_changes_without_remote_calls(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $server = MediaServer::create(['name' => 'Offline', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret', 'is_enabled' => false]);
        $account = $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        Http::fake();
        $url = '/admin/users/'.$member->id.'/account';
        $this->actingAs($admin)->studio($url, 'AdminMember')
            ->assertJsonPath('props.accounts.0.libraryEditMode', 'unavailable')
            ->assertJsonPath('props.accounts.0.saveUrl', null);
        $this->post($url.'/libraries/'.$account->id, ['all' => true])->assertStatus(409);
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
    }
}
