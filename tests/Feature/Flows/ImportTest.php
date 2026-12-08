<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Data\RemoteUser;
use App\MediaServers\MediaServerException;
use App\Models\Claim;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\ExistingUsers;
use App\Services\SiteSettings;
use App\Services\UserImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Notification::fake();
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        Http::fake(['jf.local/Users' => Http::response([
            ['Id' => 'admin0', 'Name' => 'owner', 'Policy' => ['IsAdministrator' => true]],
            ['Id' => 'u1', 'Name' => 'grandma', 'Policy' => []],
            ['Id' => 'u2', 'Name' => 'grandpa', 'Policy' => []],
        ])]);
    }

    /** Imports the users and returns their claim codes, read from the links shown to the admin. */
    private function import(array $ids): array
    {
        $this->actingAs($this->admin);
        $this->post('/admin/media-servers/'.$this->server->id.'/tools', ['action' => 'import', 'remote' => $ids])->assertSessionHas('inertia.flash_data.imports');
        auth()->logout();

        // Claim codes are shown once; make fresh ones after checking the import response.
        return Claim::orderBy('id')->get()->mapWithKeys(function (Claim $claim) {
            $code = $claim->assignCode();
            $claim->save();

            return [$claim->remote_username => $code];
        })->all();
    }

    public function test_import_rejects_stale_or_admin_selection_without_partial_import(): void
    {
        $url = '/admin/media-servers/'.$this->server->id;
        $this->actingAs($this->admin)->from($url.'/users')->post($url.'/tools', ['action' => 'import', 'remote' => ['u1', 'admin0'], 'return_to' => 'users'])
            ->assertRedirect($url.'/users')->assertSessionHasErrors('remote');
        $this->assertSame(0, Claim::count());
        $this->post($url.'/tools', ['action' => 'import', 'remote' => ['u1'], 'return_to' => 'users'])
            ->assertRedirect($url.'/users')->assertSessionHas('inertia.flash_data.imports');
        $this->assertSame(1, Claim::count());
    }

    public function test_remote_user_failure_does_not_appear_as_empty_scan(): void
    {
        $this->mock(ExistingUsers::class, function ($mock): void {
            $mock->shouldReceive('unlinked')->once()->withArgs(fn (MediaServer $server, bool $fresh, bool $throwOnFailure) => $server->is($this->server) && $fresh && $throwOnFailure)
                ->andThrow(new MediaServerException('Unavailable'));
        });
        $this->actingAs($this->admin)->getJson('/admin/media-servers/'.$this->server->id.'/unlinked')->assertStatus(503)->assertJsonPath('message', 'Unavailable');
    }

    public function test_disabled_server_tools_never_contact_the_provider(): void
    {
        $this->server->update(['is_enabled' => false]);
        $url = '/admin/media-servers/'.$this->server->id;
        $this->actingAs($this->admin)->getJson($url.'/unlinked')->assertStatus(409);
        foreach (['sync', 'sync-libraries', 'import', 'clean'] as $action) {
            $this->from($url.'/connection')->post($url.'/tools', ['action' => $action, 'remote' => ['u1']])->assertSessionHasErrors('server');
        }
        $this->assertSame(0, Claim::count());
        Http::assertNothingSent();
    }

    public function test_duplicate_remote_ids_are_rejected_before_import_or_cleanup(): void
    {
        // Replace the default stub rather than append a second matching response.
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake(['jf.local/Users' => Http::response([
            ['Id' => 'u1', 'Name' => 'grandma', 'Policy' => []],
            ['Id' => 'u1', 'Name' => 'owner', 'Policy' => ['IsAdministrator' => true]],
        ])]);
        $url = '/admin/media-servers/'.$this->server->id;
        $this->actingAs($this->admin)->getJson($url.'/unlinked')->assertStatus(503);
        foreach (['import', 'clean'] as $action) {
            $this->from($url.'/users')->post($url.'/tools', ['action' => $action, 'remote' => ['u1']])->assertSessionHasErrors('server');
        }
        $this->assertSame(0, Claim::count());
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_automatic_email_import_never_links_to_an_admin_account(): void
    {
        $this->actingAs($this->admin);
        $rows = app(UserImport::class)->import($this->server, [new RemoteUser('u1', 'remote user', $this->admin->email)]);

        $this->assertSame('failed', $rows[0]['result']);
        $this->assertSame(0, ServerAccount::count());
    }

    public function test_many_users_at_once_each_get_a_personal_link(): void
    {
        $codes = $this->import(['u1', 'u2']);
        $this->assertSame(['grandma', 'grandpa'], array_keys($codes));
        $this->assertSame(0, ServerAccount::count());
        $this->assertTrue(Claim::first()->expires_at->between(now()->addDays(29), now()->addDays(31)));
    }

    public function test_the_link_makes_the_account_and_links_the_server_user_once(): void
    {
        $code = $this->import(['u1'])['grandma'];

        $this->post('/claim/'.$code, ['name' => 'Grandma', 'email' => 'grandma@example.com', 'password' => 'Grandma-pass-1', 'password_confirmation' => 'Grandma-pass-1'])
            ->assertRedirect('/my-access');

        $account = ServerAccount::sole();
        $this->assertSame(['u1', 'grandma', 'grandma@example.com'], [$account->remote_id, $account->remote_username, $account->user->email]);
        $this->assertNotNull(Claim::sole()->used_at);
        $this->assertAuthenticatedAs($account->user);

        auth()->logout();
        $this->studio('/claim/'.$code, 'ClaimAccount')->assertJsonPath('props.claim', null);
    }

    public function test_a_signed_in_member_adds_the_server_user_to_their_account(): void
    {
        $code = $this->import(['u1'])['grandma'];
        $member = User::create(['name' => 'G', 'email' => 'g@example.com', 'password' => 'G-pass-12345']);
        $this->actingAs($member)->flushSession();

        $this->post('/claim/'.$code)->assertRedirect('/my-access');

        $this->assertSame($member->id, ServerAccount::sole()->user_id);
        $this->assertSame(1, User::members()->count());
    }

    public function test_wrong_and_expired_links_do_nothing(): void
    {
        $code = $this->import(['u1'])['grandma'];
        Claim::query()->update(['expires_at' => now()->subMinute()]);
        foreach ([$code, 'WRONG-WRONG-WRONG-WRONG'] as $tried) {
            $this->studio('/claim/'.$tried, 'ClaimAccount')->assertJsonPath('props.claim', null);
            $this->post('/claim/'.$tried, ['claimId' => Claim::sole()->id])->assertNotFound();
        }
    }

    public function test_clean_up_deletes_only_chosen_unlinked_users_never_admins_or_members(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $member = User::create(['name' => 'Grandpa', 'email' => 'gp@example.com', 'password' => 'Member-pass-1']);
        ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $this->server->id, 'remote_id' => 'u2', 'remote_username' => 'grandpa', 'status' => AccountStatus::Active]);
        $this->server->forceFill(['settings' => ['unlinked' => 1]])->save();
        Http::fake([
            'jf.local/Users/u1' => Http::response(['Id' => 'u1', 'Policy' => ['IsAdministrator' => false]]),
            'jf.local/Users/*' => Http::response(['Id' => 'x', 'Policy' => ['IsAdministrator' => true]]),
        ]);
        $this->actingAs($this->admin);

        // Members' and administrators' users are not even choices.
        $url = '/admin/media-servers/'.$this->server->id;
        $this->from($url.'/connection')->post($url.'/tools', ['action' => 'clean', 'remote' => ['u2', 'admin0']])->assertSessionHasErrors('remote');
        $this->post($url.'/tools', ['action' => 'clean', 'remote' => ['u1']])->assertRedirect($url.'/connection');

        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/Users/u1'));
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && (str_ends_with($r->url(), '/Users/u2') || str_ends_with($r->url(), '/Users/admin0')));
        $this->assertNotNull(ServerAccount::where('remote_id', 'u2')->first());
    }
}
