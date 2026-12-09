<?php

namespace Tests\Feature\Admin;

use App\Enums\ServerType;
use App\Models\Claim;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UnmanagedUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_ignore_restore_and_import_are_server_scoped(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'private-key']);
        $other = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Other', 'url' => 'http://other.local', 'api_key' => 'private-key']);
        Http::fake([
            'jf.local/Users' => Http::response([['Id' => 'u1', 'Name' => 'Anna', 'Policy' => []], ['Id' => 'a1', 'Name' => 'Admin', 'Policy' => ['IsAdministrator' => true]]]),
            'other.local/Users' => Http::response([['Id' => 'u1', 'Name' => 'Other Anna', 'Policy' => []]]),
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $home = '/admin/media-servers/unmanaged';
        $base = '/admin/media-servers/'.$server->id.'/unmanaged';
        $this->studio($home, 'UnmanagedUsers')->assertDontSee('private-key')->assertDontSee('jf.local');
        Http::assertNothingSent();
        $this->getJson($base)->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.ignored', false)->assertJsonPath('count', 1);
        $this->post($base, ['action' => 'ignore', 'remote' => 'u1'])->assertRedirect();
        $this->getJson($base)->assertOk()->assertJsonPath('users.0.ignored', true)->assertJsonPath('count', 0);
        $this->assertSame(0, $server->fresh()->setting('unlinked'));
        $this->getJson('/admin/media-servers/'.$other->id.'/unmanaged')->assertOk()->assertJsonPath('users.0.ignored', false);
        $this->post($base, ['action' => 'restore', 'remote' => 'u1'])->assertRedirect();
        $this->post($base, ['action' => 'import', 'remote' => 'a1'])->assertSessionHasErrors('remote');
        $this->post($base, ['action' => 'import', 'remote' => 'u1'])->assertRedirect()->assertSessionHas('inertia.flash_data.imports');
        $this->assertSame(1, Claim::count());
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_member_cannot_open_or_scan_unmanaged_users(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create());
        $this->get('/admin/media-servers/unmanaged')->assertRedirect();
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $this->actingAs($staff)->get('/admin/media-servers/unmanaged')->assertForbidden();
    }
}
