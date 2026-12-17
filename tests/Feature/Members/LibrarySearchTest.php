<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Contracts\SearchesLibrary;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibrarySearchTest extends TestCase
{
    use RefreshDatabase;

    private function connect(User $member, string $name, ServerType $type, string $remote, bool $enabled = true, ?array $libraries = null): void
    {
        $server = MediaServer::query()->create([
            'name' => $name, 'type' => $type, 'url' => 'https://'.strtolower($name).'.example.test',
            'api_key' => 'private-server-key', 'is_enabled' => $enabled, 'settings' => ['machine_id' => 'abcdef123456'],
        ]);
        $member->serverAccounts()->create([
            'media_server_id' => $server->id, 'remote_id' => $remote, 'status' => AccountStatus::Active, 'library_ids' => $libraries,
        ]);
    }

    public function test_only_the_members_enabled_servers_are_checked_and_silo_can_be_opened_directly(): void
    {
        User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $this->connect($member, 'Cinema', ServerType::Jellyfin, 'mine');
        $this->connect($member, 'Silo', ServerType::Silo, '8');
        $this->connect($member, 'Disabled', ServerType::Emby, 'off', enabled: false);
        $this->connect($other, 'Private', ServerType::Jellyfin, 'theirs');

        Http::preventStrayRequests();
        Http::fake([
            'cinema.example.test/Users/mine' => Http::response(['Id' => 'mine', 'Policy' => ['IsDisabled' => false, 'IsAdministrator' => false]]),
            'cinema.example.test/Users/mine/Items?*' => Http::response(['Items' => [['Id' => 'film-1', 'Name' => 'Arrival', 'Type' => 'Movie', 'ProductionYear' => 2016]]]),
        ]);

        $this->actingAs($member);
        $this->studio('/find', 'MemberLibrary')
            ->assertJsonCount(1, 'props.directServers')
            ->assertJsonPath('props.directServers.0.name', 'Silo')
            ->assertDontSee('private-server-key')->assertDontSee('Private')->assertDontSee('Disabled');
        Http::assertNothingSent();

        $this->studio('/find?q=Arrival', 'MemberLibrary', 'matches')
            ->assertJsonPath('props.matches.checked', 1)
            ->assertJsonPath('props.matches.groups.0.items.0.title', 'Arrival')
            ->assertJsonPath('props.matches.unchecked.0.name', 'Silo')
            ->assertDontSee('private-server-key')->assertDontSee('Private')->assertDontSee('Disabled');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/Users/mine/Items?') && $request['SearchTerm'] === 'Arrival');

        $member->forceFill(['access_expires_at' => now()->subDay()])->save();
        $this->studio('/find?q=Arrival', 'MemberLibrary')->assertJsonPath('props.canSearch', false)->assertJsonCount(0, 'props.directServers')->assertDontSee('Cinema');
        Http::assertSentCount(2);
    }

    public function test_plex_uses_the_matching_accepted_share_token_and_checks_the_library(): void
    {
        User::factory()->create(['is_admin' => true]);
        $this->actingAs($member = User::factory()->create());
        $this->connect($member, 'Plex', ServerType::Plex, '17', libraries: ['201']);
        Http::preventStrayRequests();
        Http::fake([
            'clients.plex.tv/api/v2/shared_servers/owned/accepted' => Http::response([
                ['id' => 50, 'invitedId' => 17, 'machineIdentifier' => 'abcdef123456'],
                ['id' => 51, 'invitedId' => 18, 'machineIdentifier' => 'abcdef123456'],
            ]),
            'plex.tv/api/servers/abcdef123456/shared_servers' => Http::response('<MediaContainer><SharedServer id="51" userID="18" accessToken="other-token"/><SharedServer id="50" userID="17" accessToken="member-token"/></MediaContainer>'),
            'plex.tv/api/servers/abcdef123456/shared_servers/50' => Http::response('<MediaContainer><SharedServer id="50"><Section id="201" key="3" shared="1"/><Section id="202" key="4" shared="1"/></SharedServer></MediaContainer>'),
            'plex.example.test/hubs/search?*' => Http::response(['MediaContainer' => ['Hub' => [['Metadata' => [
                ['ratingKey' => '66', 'title' => 'Arrival', 'type' => 'movie', 'librarySectionID' => 3],
                ['ratingKey' => '67', 'title' => 'Hidden film', 'type' => 'movie', 'librarySectionID' => 4],
            ]]]]]),
            'plex.example.test/library/metadata/66?*' => Http::response(['MediaContainer' => ['Metadata' => [
                ['ratingKey' => '66', 'Guid' => [['id' => 'tmdb://329865']], 'Media' => [['id' => 1]]],
            ]]]),
        ]);

        $this->studio('/find?q=Arrival', 'MemberLibrary', 'matches')->assertJsonPath('props.matches.groups.0.items.0.title', 'Arrival')
            ->assertJsonCount(1, 'props.matches.groups.0.items')
            ->assertDontSee('Hidden film')->assertDontSee('member-token');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/hubs/search?') && $request->hasHeader('X-Plex-Token', 'member-token'));
        $account = $member->serverAccounts()->sole();
        $driver = $account->mediaServer->driver();
        $this->assertInstanceOf(SearchesLibrary::class, $driver);
        $items = $driver->searchLibrary($account, 'Arrival', withProviderIds: true);
        $this->assertSame(329865, $items[0]['providerId'] ?? null);
        $this->assertCount(1, $items);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/library/metadata/66?') && $request->hasHeader('X-Plex-Token', 'member-token'));
    }

    public function test_rechecking_and_prefilling_support_require_the_members_own_server(): void
    {
        User::factory()->create(['is_admin' => true]);
        $this->actingAs($member = User::factory()->create());
        $other = User::factory()->create();
        $this->connect($member, 'Plex', ServerType::Plex, '17');
        $this->connect($other, 'Private', ServerType::Plex, '19');
        $owned = $member->serverAccounts()->sole();
        $owned->update(['status' => AccountStatus::Pending]);
        $foreign = $other->serverAccounts()->sole();
        $foreign->update(['status' => AccountStatus::Pending]);

        Http::preventStrayRequests();
        Http::fake(['clients.plex.tv/api/v2/shared_servers/owned/accepted' => Http::response([
            ['id' => 50, 'invitedId' => 17, 'invited' => ['username' => 'Member'], 'machineIdentifier' => 'abcdef123456'],
        ])]);

        $this->post('/my-access/'.$foreign->id.'/check')->assertNotFound();
        $this->studio('/help?server='.$foreign->media_server_id, 'MemberHelp')->assertJsonPath('props.reportServer', null);
        $this->studio('/help?server='.$owned->media_server_id, 'MemberHelp')->assertJsonPath('props.reportServer', $owned->media_server_id);
        $this->post('/my-access/'.$owned->id.'/check')->assertRedirect(route('filament.app.studio.access').'#server-'.$owned->id);
        $this->assertSame(AccountStatus::Active, $owned->fresh()->status);
        Http::assertSentCount(1);
    }
}
