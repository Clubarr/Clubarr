<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\MemberNote;
use App\Notifications\PasswordResetLink;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MemberAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->actingAs($this->admin);
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        foreach (['films' => 'Films', 'kids' => 'Kids', 'tv' => 'TV'] as $id => $name) {
            Library::create(['media_server_id' => $this->server->id, 'external_id' => $id, 'name' => $name]);
        }
    }

    private function member(string $name, ?array $libraries = null): User
    {
        $user = User::create(['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'x']);
        ServerAccount::create(['user_id' => $user->id, 'media_server_id' => $this->server->id, 'remote_id' => strtolower($name), 'remote_username' => strtolower($name), 'status' => AccountStatus::Active, 'library_ids' => $libraries]);

        return $user;
    }

    public function test_an_admin_changes_a_members_libraries_on_the_server(): void
    {
        $anna = $this->member('Anna');
        Http::fake(['jf.local/Users/anna' => Http::response(['Id' => 'anna', 'Policy' => ['IsAdministrator' => false]]), 'jf.local/Users/anna/Policy' => Http::response(null, 204)]);
        $account = $anna->serverAccounts()->sole();

        $url = '/admin/users/'.$anna->id.'/account';
        $this->post($url.'/libraries/'.$account->id, ['all' => false, 'libraries' => ['films', 'tv']])->assertRedirect($url);

        $this->assertSame(['films', 'tv'], $account->fresh()->library_ids);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/Policy') && $r['EnabledFolders'] === ['films', 'tv'] && $r['EnableAllFolders'] === false);

        $this->post($url.'/libraries/'.$account->id, ['all' => true])->assertRedirect($url);
        $this->assertNull($account->fresh()->library_ids);
    }

    public function test_admin_checks_one_server_and_sees_observed_library_differences(): void
    {
        $anna = $this->member('Anna', ['films']);
        $account = $anna->serverAccounts()->sole();
        $other = $this->member('Other')->serverAccounts()->sole();
        Http::fake(['jf.local/Users/anna' => Http::response(['Id' => 'anna', 'Policy' => [
            'IsDisabled' => false, 'EnableAllFolders' => false, 'EnabledFolders' => ['kids'],
        ]])]);

        $url = '/admin/users/'.$anna->id.'/account';
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.0.savedLibraries', 'Films')
            ->assertJsonPath('props.accounts.0.remoteLibraries', null);
        Http::assertNothingSent();
        $this->post($url.'/server/'.$other->id.'/check')->assertNotFound();
        $this->post($url.'/server/'.$account->id.'/check')->assertRedirect($url.'#server-account-'.$account->id);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.0.remoteLibraries', 'Kids')
            ->assertJsonPath('props.accounts.0.libraryDifference', true)->assertJsonPath('props.accounts.0.state', 'confirmed');
        Http::assertSentCount(1);
        $this->assertSame(['films'], $account->fresh()->library_ids);
    }

    public function test_admin_can_reconcile_only_the_selected_linked_account(): void
    {
        $anna = $this->member('Anna');
        $linked = $anna->serverAccounts()->sole();
        $policy = ['IsDisabled' => false, 'EnableAllFolders' => true, 'EnabledFolders' => []];
        Http::preventStrayRequests()->fake([
            'jf.local/Users/anna' => function () use (&$policy) {
                return Http::response(['Id' => 'anna', 'Policy' => $policy]);
            },
            'jf.local/Users/anna/Policy' => function ($request) use (&$policy) {
                $policy = $request->data();

                return Http::response(null, 204);
            },
        ]);
        $url = '/admin/users/'.$anna->id.'/account';
        $action = $url.'/server/'.$linked->id.'/';
        $this->post($action.'check')->assertRedirect();
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.0.savedLibraries', null)
            ->assertJsonPath('props.accounts.0.remoteLibraries', 'All libraries');
        $this->post($action.'copy-libraries')->assertRedirect();
        $this->assertTrue($linked->fresh()->knowsLibraryAccess());
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');

        $policy['EnableAllFolders'] = false;
        $policy['EnabledFolders'] = ['kids'];
        $this->post($action.'check')->assertRedirect();
        $this->post($action.'apply-libraries')->assertRedirect();
        $this->assertTrue($policy['EnableAllFolders']);

        $policy['IsDisabled'] = true;
        $this->post($action.'check')->assertRedirect();
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.0.accessDifference', true);
        $this->post($action.'sync-access')->assertRedirect();
        $this->assertFalse($policy['IsDisabled']);
    }

    public function test_admin_emails_and_checks_the_member_plex_step_without_touching_other_access(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        $anna = $this->member('Anna');
        $plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Plex', 'url' => 'http://plex.local', 'api_key' => 'plex-token', 'settings' => ['machine_id' => 'home']]);
        $account = $anna->serverAccounts()->create(['media_server_id' => $plex->id, 'status' => AccountStatus::Pending, 'remote_id' => '42', 'remote_username' => 'anna-plex']);
        Http::fake(['clients.plex.tv/api/v2/shared_servers/owned/accepted' => Http::response([[
            'machineIdentifier' => 'home', 'invitedId' => 42, 'invited' => ['username' => 'anna-plex'],
        ]])]);
        $url = '/admin/users/'.$anna->id.'/account';
        $action = $url.'/server/'.$account->id;

        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.1.state', 'plex_waiting');
        $this->post($action.'/remind')->assertRedirect();
        $this->post($action.'/remind')->assertRedirect();
        Notification::assertSentToTimes($anna, MemberNote::class, 1);
        $this->post($action.'/check')->assertRedirect($url.'#server-account-'.$account->id);
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.1.remindUrl', null);
        Http::assertSentCount(1);
    }

    public function test_admin_can_replace_an_expired_silo_link_without_exposing_it_in_admin(): void
    {
        $anna = $this->member('Anna');
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'silo-token']);
        $account = $anna->serverAccounts()->create(['media_server_id' => $silo->id, 'status' => AccountStatus::Pending, 'claim_id' => '12', 'claim_url' => 'http://silo.local/invite/OLDPRIVATE']);
        Http::fake(fn ($request) => $request->method() === 'GET'
            ? Http::response(['items' => [['id' => 12, 'status' => 'expired'], ['id' => 13, 'status' => 'pending']]])
            : Http::response(['invitation' => ['id' => 13], 'claim_url' => 'http://silo.local/invite/NEWPRIVATE']));
        $url = '/admin/users/'.$anna->id.'/account';
        $action = $url.'/server/'.$account->id;
        $this->post($action.'/check')->assertRedirect();
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.1.state', 'silo_link_expired');
        $this->post($action.'/replace-link')->assertRedirect($url.'#server-account-'.$account->id);
        $this->post($action.'/replace-link')->assertRedirect();
        $this->assertSame('13', $account->fresh()->claim_id);
        $this->studio($url, 'AdminMember')->assertJsonPath('props.accounts.0.id', $anna->serverAccounts()->where('media_server_id', $this->server->id)->sole()->id)
            ->assertJsonPath('props.accounts.1.id', $account->id)
            ->assertJsonPath('props.accounts.1.state', 'silo_waiting')->assertDontSee('NEWPRIVATE');
        $this->assertCount(1, Http::recorded(fn ($request) => $request->method() === 'POST'));
    }

    public function test_bulk_end_date_and_pause_never_touch_the_admin_doing_it(): void
    {
        $a = $this->member('Anna');
        $b = $this->member('Bo');
        Http::fake(['jf.local/Users/*' => Http::response(['Id' => 'x', 'Policy' => ['IsAdministrator' => false]]), 'jf.local/Users/*/Policy' => Http::response(null, 204)]);

        $url = '/admin/users/bulk';
        $this->from('/admin/users')->post($url, ['action' => 'extend', 'members' => [$a->id, $b->id, $this->admin->id], 'days' => 10])
            ->assertSessionHasErrors('members');
        $this->assertNull($a->fresh()->access_expires_at);
        $this->post($url, ['action' => 'extend', 'members' => [$a->id, $b->id], 'days' => 10])->assertRedirect('/admin/users');
        $this->assertTrue($a->fresh()->access_expires_at->between(now()->addDays(9), now()->addDays(11)));
        $this->assertNull($this->admin->fresh()->access_expires_at);

        $this->post($url, ['action' => 'disable', 'members' => [$a->id, $b->id]])->assertRedirect('/admin/users');
        $this->assertNotNull($b->fresh()->disabled_at);
        $this->assertNull($this->admin->fresh()->disabled_at);
    }

    public function test_batch_retry_only_reconciles_failed_members_without_extending_twice(): void
    {
        $anna = $this->member('Anna');
        $bo = $this->member('Bo');
        User::factory()->create(['name' => 'No server']);
        $directory = '/admin/users?server_filter='.$this->server->id;
        $this->studio($directory, 'Directory')->assertJsonCount(2, 'props.records.data');
        ServerAccount::query()->update(['status' => AccountStatus::Disabled]);
        $fail = true;
        Http::preventStrayRequests()->fake([
            'jf.local/Users/anna/Policy' => function () use (&$fail) {
                return Http::response(null, $fail ? 503 : 204);
            },
            'jf.local/Users/bo/Policy' => Http::response(null, 204),
            'jf.local/Users/*' => Http::response(['Id' => 'x', 'Policy' => ['IsAdministrator' => false]]),
        ]);
        $url = '/admin/users/bulk';
        $this->from($directory)->post($url, ['action' => 'extend', 'members' => [$anna->id, $bo->id], 'days' => 10])
            ->assertRedirect($directory)->assertSessionHas('inertia.flash_data.memberBatchFailures');
        $result = session('inertia.flash_data.memberBatchFailures');
        $this->assertSame(['Anna'], array_column($result['rows'], 'member'));
        $this->assertSame(AccountStatus::Active, $bo->serverAccounts()->sole()->status);
        $end = $anna->fresh()->access_expires_at->timestamp;
        $fail = false;
        $this->post($url, ['retry' => $result['retry']])->assertRedirect($directory);
        $this->assertSame(AccountStatus::Active, $anna->serverAccounts()->sole()->status);
        $this->assertSame($end, $anna->fresh()->access_expires_at->timestamp);
        $this->post($url, ['retry' => $result['retry']])->assertRedirect($directory);
        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), '/bo/Policy')));
    }

    public function test_the_dashboard_shows_members_watching_and_events(): void
    {
        $this->member('Anna');
        app(SiteSettings::class)->set(['tracearr_url' => 'http://tr.local', 'tracearr_api_key' => 'trr_pub_x']);
        Http::fake(['tr.local/api/v2/public/streams' => Http::response(['data' => [['username' => 'anna', 'media_title' => 'Dune', 'media_type' => 'movie', 'player' => 'Apple TV']]]),
            'tr.local/*' => Http::response(['data' => []])]);

        $this->studio('/admin/management', 'AdminManagement', 'activity')->assertJsonPath('props.activity.watching.now.0.title', 'Dune')
            ->assertJsonPath('props.activity.watching.now.0.player', 'Apple TV')->assertJsonCount(12, 'props.activity.weeks')
            ->assertJsonPath('props.activity.weeks.11.joined', 1)->assertJsonPath('props.activity.weeks.11.total', 1);
    }

    public function test_member_tools_obey_role_and_account_scope(): void
    {
        Notification::fake();
        $anna = $this->member('Anna');
        $account = $anna->serverAccounts()->sole();
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $path = '/admin/users/'.$anna->id.'/account';
        $adminPath = '/admin/users/'.$this->admin->id.'/account';

        $csv = $this->get('/admin/users/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString($anna->email, $csv->streamedContent());
        $this->delete($adminPath)->assertForbidden();
        $this->actingAs($moderator)->flushSession();
        $this->get('/admin/users/export')->assertForbidden();
        $this->delete($adminPath)->assertForbidden();
        $this->post($adminPath.'/password')->assertForbidden();
        $this->post($path.'/password')->assertRedirect($path);
        Notification::assertSentTo($anna, PasswordResetLink::class);
        $other = User::factory()->create();
        $this->delete('/admin/users/'.$other->id.'/account/server/'.$account->id)->assertNotFound();
        $this->assertModelExists($account);
    }

    public function test_group_rules_apply_and_the_member_page_shows_everything(): void
    {
        $anna = $this->member('Anna');
        $anna->forceFill(['access_expires_at' => now()->addDays(3), 'max_streams' => 1, 'admin_note' => 'Mum\'s friend'])->save();
        $family = MemberGroup::create(['name' => 'Family', 'color' => 'success', 'no_end' => true, 'max_streams' => 4]);
        $friends = MemberGroup::create(['name' => 'Friends', 'max_streams' => 2]);

        $this->from('/admin/users')->post('/admin/users/bulk', ['action' => 'add-group', 'members' => [$anna->id], 'group' => $friends->id])->assertRedirect('/admin/users');
        $this->assertSame(2, $anna->fresh()->max_streams);
        $this->from('/admin/users')->post('/admin/users/bulk', ['action' => 'add-group', 'members' => [$anna->id], 'group' => $family->id])->assertRedirect('/admin/users');
        $this->assertSame([null, 4], [$anna->fresh()->access_expires_at, $anna->fresh()->max_streams]); // the most generous

        $this->studio('/admin/users/'.$anna->id.'/account', 'AdminMember')
            ->assertJsonPath('props.member.admin_note', "Mum's friend")
            ->assertJsonPath('props.accounts.0.name', 'Home')
            ->assertJsonCount(2, 'props.member.groupNames');
        $this->get('/admin/users/'.$anna->id.'/edit')->assertRedirect('/admin/users/'.$anna->id.'/account');
    }

    public function test_a_group_can_be_created_and_updated_from_vue(): void
    {
        $url = '/admin/member-groups';
        $data = ['name' => 'Family', 'color' => 'success', 'no_end' => false, 'max_streams' => 3, 'seerr_access' => false];
        $this->from($url)->post($url, $data)->assertRedirect($url);
        $group = MemberGroup::sole();
        $anna = $this->member('Anna');
        $anna->groups()->attach($group);
        $this->studio($url, 'AdminOnboarding')->assertJsonPath('props.records.data.0.users_count', 1);
        $this->from($url)->post($url.'/'.$group->id, array_replace($data, ['max_streams' => 5, 'seerr_access' => true]))->assertRedirect($url);
        $this->assertSame([5, true], [$anna->fresh()->max_streams, $anna->fresh()->seerr_access]);
    }
}
