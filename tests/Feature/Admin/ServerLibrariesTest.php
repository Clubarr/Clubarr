<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\ServerSync;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ServerLibrariesTest extends TestCase
{
    use RefreshDatabase;

    private function server(string $name): MediaServer
    {
        return MediaServer::create(['name' => $name, 'type' => ServerType::Silo, 'url' => 'https://private.example.test', 'api_key' => 'private-server-key', 'is_enabled' => true]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Http::fake();
    }

    private function invite(MediaServer $server, string $label, ?array $ids, bool $template = false): Invitation
    {
        $invitation = new Invitation(['label' => $label, 'max_uses' => 3]);
        $invitation->is_template = $template;
        $invitation->assignCode();
        $invitation->save();
        $invitation->mediaServers()->attach($server->id, ['library_ids' => $ids === null ? null : json_encode($ids)]);

        return $invitation;
    }

    public function test_catalog_distinguishes_all_restricted_unknown_and_missing_scope(): void
    {
        $server = $this->server('Cinema');
        $other = $this->server('Other');
        $films = $server->libraries()->create(['name' => 'Films', 'external_id' => 'films', 'kind' => 'movie']);
        $server->libraries()->create(['name' => 'Series', 'external_id' => 'series', 'kind' => 'show']);
        $other->libraries()->create(['name' => 'Other private library', 'external_id' => 'films', 'kind' => 'movie']);
        foreach ([
            ['library_access_known' => true, 'library_ids' => null],
            ['library_ids' => ['films', 'removed']],
            ['library_ids' => null],
            ['library_ids' => []],
        ] as $attributes) {
            User::factory()->create()->serverAccounts()->create($attributes + ['media_server_id' => $server->id, 'status' => AccountStatus::Active]);
        }
        User::factory()->create()->serverAccounts()->create(['media_server_id' => $other->id, 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        $template = $this->invite($server, 'Broken template', ['films', 'removed'], true);
        $this->invite($server, 'All libraries', null);
        $this->invite($other, 'Other private template', ['films'], true);
        $url = '/admin/media-servers/'.$server->id.'/libraries';

        $this->studio($url.'?library='.$films->id, 'ServerLibraries')
            ->assertJsonPath('props.counts.libraries', 2)
            ->assertJsonPath('props.counts.accounts', 4)
            ->assertJsonPath('props.counts.unknown', 1)
            ->assertJsonPath('props.counts.accountMissing', 1)
            ->assertJsonPath('props.invitationCounts.missing', 1)
            ->assertJsonPath('props.records.data.0.accountScopes', 2)
            ->assertJsonPath('props.records.data.0.invitationScopes', 2)
            ->assertJsonPath('props.records.data.1.accountScopes', 1)
            ->assertJsonPath('props.records.data.1.invitationScopes', 1)
            ->assertJsonCount(2, 'props.selected.accounts')
            ->assertJsonCount(2, 'props.selected.invitations')
            ->assertJsonPath('props.issues.invitations.0.id', $template->id)
            ->assertDontSee('Other private library')->assertDontSee('Other private template')->assertDontSee('private-server-key')->assertDontSee('private.example.test');
        $this->studio($url.'?search=Series&kind=show', 'ServerLibraries')->assertJsonPath('props.records.total', 1)->assertJsonPath('props.records.data.0.name', 'Series');
        Http::assertNothingSent();
        $this->get($url.'?library='.$other->libraries()->firstOrFail()->id)->assertNotFound();
    }

    public function test_invitation_and_member_details_are_permission_gated(): void
    {
        $server = $this->server('Cinema');
        $library = $server->libraries()->create(['name' => 'Films', 'external_id' => 'films', 'kind' => 'movie']);
        User::factory()->create(['name' => 'Private member'])->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Pending, 'library_ids' => ['films', 'removed']]);
        $this->invite($server, 'Private invitation', ['films', 'removed'], true);
        $role = StaffRole::create(['name' => 'Server only', 'permissions' => [Permission::SERVERS]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]))->flushSession();
        $url = '/admin/media-servers/'.$server->id.'/libraries?library='.$library->id;
        $this->studio($url, 'ServerLibraries')
            ->assertJsonPath('props.counts.accountMissing', 1)
            ->assertJsonPath('props.invitationCounts', null)
            ->assertJsonPath('props.records.data.0.invitationScopes', null)
            ->assertJsonPath('props.selected.accounts', null)
            ->assertJsonPath('props.selected.invitations', null)
            ->assertDontSee('Private member')->assertDontSee('Private invitation');
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']))->flushSession();
        $this->get($url)->assertForbidden();
    }

    public function test_library_only_sync_does_not_run_user_sync_and_rejects_disabled_servers(): void
    {
        $server = $this->server('Cinema');
        $url = '/admin/media-servers/'.$server->id;
        $this->mock(ServerSync::class, function ($mock) use ($server): void {
            $mock->shouldReceive('syncLibraries')->once()->withArgs(fn (MediaServer $candidate) => $candidate->is($server))->andReturn(3);
            $mock->shouldNotReceive('syncUsers');
            $mock->shouldNotReceive('check');
        });
        $this->post($url.'/tools', ['action' => 'sync-libraries', 'return_to' => 'libraries'])->assertRedirect($url.'/libraries');
        $server->update(['is_enabled' => false]);
        $this->from($url.'/libraries')->post($url.'/tools', ['action' => 'sync-libraries', 'return_to' => 'libraries'])->assertSessionHasErrors('server');
    }
}
