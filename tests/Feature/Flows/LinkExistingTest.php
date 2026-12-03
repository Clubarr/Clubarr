<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Users that already exist on a server: linked by the member (with its password), by an admin, or on an invitation. */
class LinkExistingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
    }

    private function fakeLogin(): void
    {
        Http::fake(function (Request $r) {
            if (str_ends_with($r->url(), '/Users/AuthenticateByName')) {
                return match ($r['Username'].'|'.$r['Pw']) {
                    'anna|right-pass' => Http::response(['User' => ['Id' => 'j9', 'Name' => 'anna', 'Policy' => ['IsAdministrator' => false]], 'AccessToken' => 'tok']),
                    'boss|right-pass' => Http::response(['User' => ['Id' => 'j1', 'Name' => 'boss', 'Policy' => ['IsAdministrator' => true]], 'AccessToken' => 'tok']),
                    default => Http::response(null, 401),
                };
            }
            if (str_ends_with($r->url(), '/Users/j9')) {
                return Http::response(['Id' => 'j9', 'Policy' => ['IsAdministrator' => false]]);
            }

            return Http::response(null, 204);
        });
    }

    public function test_a_member_links_their_own_user_with_its_password_never_an_admin(): void
    {
        $this->fakeLogin();
        $anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->actingAs($anna);

        $this->post('/my-access/link', ['server' => $this->server->id, 'username' => 'anna', 'password' => 'wrong'])->assertSessionHasErrors('access');
        $this->post('/my-access/link', ['server' => $this->server->id, 'username' => 'boss', 'password' => 'right-pass'])->assertSessionHasErrors('access');
        $this->assertSame(0, ServerAccount::count());

        $this->post('/my-access/link', ['server' => $this->server->id, 'username' => 'anna', 'password' => 'right-pass'])->assertRedirect('/my-access');
        $this->assertSame(['j9', 'anna', AccountStatus::Active], [ServerAccount::sole()->remote_id, ServerAccount::sole()->remote_username, ServerAccount::sole()->status]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/Sessions/Logout'));
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/AuthenticateByName') && str_contains((string) json_encode($r->headers()), 'Token="k"'));

        // Taken now: nobody else can link it.
        $bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'Member-pass-1']);
        $this->actingAs($bo)->flushSession();
        $this->post('/my-access/link', ['server' => $this->server->id, 'username' => 'anna', 'password' => 'right-pass'])->assertSessionHasErrors('access');
        $this->assertSame(1, ServerAccount::count());
    }

    public function test_an_admin_links_a_server_user_to_a_member(): void
    {
        Http::fake(['jf.local/Users' => Http::response([['Id' => 'j5', 'Name' => 'grandma', 'Policy' => []], ['Id' => 'j1', 'Name' => 'boss', 'Policy' => ['IsAdministrator' => true]]])]);
        $anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->actingAs($this->admin);

        $url = '/admin/users/'.$anna->id.'/account';
        $this->getJson($url.'/remote-users/'.$this->server->id)->assertOk()
            ->assertJsonCount(1, 'users')->assertJsonPath('users.0.id', 'j5');
        $this->from($url)->post($url.'/server', ['server' => $this->server->id, 'remote' => 'j1'])->assertSessionHasErrors('remote');
        $this->post($url.'/server', ['server' => $this->server->id, 'remote' => 'j5'])->assertRedirect($url);
        $this->assertSame(['j5', 'grandma'], [ServerAccount::sole()->remote_id, ServerAccount::sole()->remote_username]);
    }

    public function test_an_admin_adds_a_member_with_existing_plex_or_silo_access_without_provisioning(): void
    {
        $plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Plex', 'url' => 'http://plex.local', 'api_key' => 'owner', 'settings' => ['machine_id' => 'mine']]);
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'owner']);
        Http::preventStrayRequests()->fake([
            'clients.plex.tv/api/v2/shared_servers/owned/accepted' => Http::response([
                ['machineIdentifier' => 'mine', 'invitedId' => 80, 'invited' => ['username' => 'annaPlex', 'email' => 'anna@example.com']],
                ['machineIdentifier' => 'different', 'invitedId' => 81, 'invited' => ['username' => 'someoneElse']],
            ]),
            'silo.local/api/v2/admin/users*' => Http::response(['items' => [
                ['id' => 's9', 'username' => 'annaSilo', 'email' => 'anna@example.com', 'role' => 'user'],
                ['id' => 's1', 'username' => 'siloAdmin', 'role' => 'admin'],
            ]]),
        ]);
        $this->actingAs($this->admin);
        $url = '/admin/users/new';
        $this->getJson("$url/remote-users/{$plex->id}")->assertOk()
            ->assertJsonCount(1, 'users')->assertJsonPath('users.0.id', '80');
        $this->getJson("$url/remote-users/{$silo->id}")->assertOk()
            ->assertJsonCount(1, 'users')->assertJsonPath('users.0.id', 's9');
        $data = ['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-12345',
            'seerr_access' => true, 'request_limit' => 5, 'ends' => now()->addMonth()->format('Y-m-d\TH:i')];
        $this->from($url)->post($url, $data + ['server' => $silo->id, 'remote' => 's1'])->assertSessionHasErrors('remote');
        $this->assertFalse(User::where('email', $data['email'])->exists());

        $this->post($url, $data + ['server' => $plex->id, 'remote' => '80'])->assertSessionHasNoErrors();
        $anna = User::where('email', $data['email'])->sole();
        $this->assertSame([true, 5, $data['ends']], [$anna->seerr_access, $anna->request_limit, $anna->access_expires_at->format('Y-m-d\TH:i')]);
        $this->assertSame(['80', 'annaPlex', AccountStatus::Active], [ServerAccount::sole()->remote_id, ServerAccount::sole()->remote_username, ServerAccount::sole()->status]);
        $account = "/admin/users/{$anna->id}/account";
        $this->post("$account/server", ['server' => $silo->id, 'remote' => 's9'])->assertRedirect($account);
        $this->from($url)->post($url, ['email' => 'bo@example.com'] + $data + ['server' => $plex->id, 'remote' => '80'])->assertSessionHasErrors('remote');
        $this->assertFalse(User::whereEmail('bo@example.com')->exists());
        $this->assertSame(0, Invitation::count());
        Notification::assertNothingSent();
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');

        $this->actingAs($anna)->flushSession();
        $this->studio('/my-access', 'MemberAccess')->assertJsonPath('props.accounts.0.name', 'Plex')
            ->assertJsonPath('props.accounts.0.status', 'active')->assertJsonPath('props.accounts.1.name', 'Silo')
            ->assertJsonPath('props.accounts.1.status', 'active');
    }

    public function test_an_invitation_can_take_a_user_they_already_have_and_never_deletes_it(): void
    {
        $this->fakeLogin();
        $invitation = new Invitation(['max_uses' => 1]);
        $code = $invitation->assignCode();
        $invitation->save();
        $invitation->mediaServers()->attach($this->server->id);

        $this->post('/join/'.$code, ['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Anna-pass-12345', 'password_confirmation' => 'Anna-pass-12345',
            'existing' => true, 'existing_username' => 'anna', 'existing_password' => 'right-pass'])->assertSessionHasNoErrors()->assertRedirect();

        $account = ServerAccount::sole();
        $this->assertSame(['j9', $invitation->id], [$account->remote_id, $account->invitation_id]);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/Users/New'));
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
    }
}
