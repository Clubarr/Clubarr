<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityImport;
use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TracearrMappingTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER = '7ba31a8d-c4d0-41ce-b5ef-fb902926325c';

    private const OTHER = 'fba31a8d-c4d0-41ce-b5ef-fb902926325c';

    private const IDENTITY = '6ba31a8d-c4d0-41ce-b5ef-fb902926325c';

    private const ACCOUNT = '8ba31a8d-c4d0-41ce-b5ef-fb902926325c';

    private function configure(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'tracearr_url' => 'http://tr.local', 'tracearr_api_key' => 'trr_pub_secret']);
    }

    private function local(string $name = 'Cinema', string $type = 'silo'): MediaServer
    {
        return MediaServer::create(['name' => $name, 'type' => $type, 'url' => 'http://'.strtolower($name).'.local', 'api_key' => 'key']);
    }

    private function inventory(): array
    {
        return ['data' => [
            ['server_id' => self::SERVER, 'server_name' => 'Cinema', 'server_type' => 'silo', 'status' => 'up', 'historical' => false, 'secret' => 'private-provider-field'],
            ['server_id' => self::OTHER, 'server_name' => 'Jellyfin', 'server_type' => 'jellyfin', 'status' => 'up', 'historical' => false],
            ['server_id' => self::ACCOUNT, 'server_name' => 'Archived', 'server_type' => 'silo', 'status' => 'unknown', 'historical' => true],
        ]];
    }

    public function test_picker_filters_provider_and_marks_existing_assignments_without_exposing_credentials(): void
    {
        $this->configure();
        $server = $this->local();
        $other = $this->local('Other');
        $other->update(['tracearr_server_id' => self::SERVER]);
        $admin = User::factory()->create(['is_admin' => true]);
        Http::preventStrayRequests()->fake(['tr.local/api/v2/public/servers' => Http::response($this->inventory())]);
        $url = '/admin/media-servers/tracearr-options/'.$server->id.'?type=silo';
        $this->actingAs($admin)->getJson($url)->assertOk()
            ->assertJsonPath('configured', true)->assertJsonCount(1, 'servers')
            ->assertJsonPath('servers.0.id', self::SERVER)->assertJsonPath('servers.0.assigned', true)
            ->assertJsonPath('servers.0.name', 'Cinema')->assertDontSee('trr_pub_secret')->assertDontSee('private-provider-field');
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
    }

    public function test_changed_mapping_must_exist_and_match_provider_but_unchanged_settings_can_save_offline(): void
    {
        $this->configure();
        $server = $this->local();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Http::preventStrayRequests()->fake(['tr.local/api/v2/public/servers' => Http::response($this->inventory())]);
        $url = '/admin/media-servers/'.$server->id.'/connection';
        $data = ['name' => $server->name, 'url' => $server->url, 'is_enabled' => true, 'monitoring_source' => 'tracearr', 'tracearr_server_id' => self::OTHER];
        $this->post($url, $data)->assertSessionHasErrors('tracearr_server_id');
        $this->assertNull($server->fresh()->tracearr_server_id);
        $data['tracearr_server_id'] = self::SERVER;
        $this->post($url, $data)->assertRedirect('/admin/media-servers');
        $this->assertSame(self::SERVER, $server->fresh()->tracearr_server_id);
        Http::fake(['tr.local/api/v2/public/servers' => Http::response([], 503)]);
        $this->post($url, $data)->assertRedirect('/admin/media-servers');
        Http::assertNothingSent();
    }

    public function test_finalized_history_uses_exact_external_account_id_and_keeps_stable_chain_identity(): void
    {
        $this->configure();
        $this->travelTo(now()->startOfSecond());
        $server = $this->local();
        $server->update(['monitoring_source' => 'tracearr', 'tracearr_server_id' => self::SERVER, 'monitoring_since' => now()]);
        $member = User::factory()->create();
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'remote_username' => 'real-name', 'status' => AccountStatus::Active]);
        $other = User::factory()->create();
        $other->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '43', 'remote_username' => 'Alias', 'status' => AccountStatus::Active]);
        $this->travel(2)->hours();
        $row = ['id' => 'chain-one', 'server_id' => self::SERVER, 'server_type' => 'silo', 'media_type' => 'movie',
            'media_title' => 'Arrival', 'started_at' => now()->subHour()->toIso8601String(), 'stopped_at' => now()->subMinutes(5)->toIso8601String(),
            'duration_ms' => 1800000, 'user' => ['id' => self::IDENTITY, 'server_user_id' => self::ACCOUNT, 'username' => 'Alias']];
        $history = [$row, array_replace($row, ['id' => 'unverified', 'user' => ['id' => self::IDENTITY, 'server_user_id' => self::OTHER, 'username' => 'Alias']])];
        $accounts = ['data' => [['id' => self::IDENTITY, 'accounts' => [
            ['server_id' => self::SERVER, 'server_type' => 'silo', 'server_user_id' => self::ACCOUNT, 'external_user_id' => '42', 'removed_at' => null],
            ['server_id' => self::OTHER, 'server_type' => 'silo', 'server_user_id' => self::OTHER, 'external_user_id' => '43', 'removed_at' => null],
        ]]], 'meta' => ['nextCursor' => null]];
        Http::preventStrayRequests()->fake([
            'tr.local/api/v2/public/history*' => function () use (&$history) {
                return Http::response(['data' => $history, 'meta' => ['nextCursor' => null]]);
            },
            'tr.local/api/v2/public/users?*' => Http::response($accounts),
        ]);
        $this->assertSame(2, app(ActivityImport::class)->fromWatchSource(7));
        $matched = PlaySession::where('session_key', 'tr:'.hash('sha256', 'chain-one'))->sole();
        $this->assertSame($member->id, $matched->user_id);
        $this->assertSame('real-name', $matched->remote_user);
        $this->assertNull(PlaySession::where('session_key', 'tr:'.hash('sha256', 'unverified'))->sole()->user_id);
        $history[0]['started_at'] = now()->subMinutes(59)->toIso8601String();
        $this->assertSame(0, app(ActivityImport::class)->fromWatchSource(7));
        $this->assertSame(2, PlaySession::count());
    }

    public function test_removed_or_incomplete_correlation_never_guesses_a_member(): void
    {
        $this->configure();
        $this->travelTo(now()->startOfSecond());
        $server = $this->local();
        $server->update(['monitoring_source' => 'tracearr', 'tracearr_server_id' => self::SERVER, 'monitoring_since' => now()]);
        User::factory()->create()->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'remote_username' => 'Alias', 'status' => AccountStatus::Active]);
        $this->travel(2)->hours();
        Http::preventStrayRequests()->fake([
            'tr.local/api/v2/public/history*' => Http::response(['data' => [[
                'id' => 'chain', 'server_id' => self::SERVER, 'server_type' => 'silo', 'media_title' => 'Film',
                'started_at' => now()->subHour()->toIso8601String(), 'stopped_at' => now()->subMinutes(5)->toIso8601String(),
                'user' => ['id' => self::IDENTITY, 'server_user_id' => self::ACCOUNT, 'username' => 'Alias'],
            ]], 'meta' => ['nextCursor' => null]]),
            'tr.local/api/v2/public/users?*' => Http::response(['data' => [['id' => self::IDENTITY, 'accounts' => [[
                'server_id' => self::SERVER, 'server_type' => 'silo', 'server_user_id' => self::ACCOUNT, 'external_user_id' => '42', 'removed_at' => now()->toIso8601String(),
            ]]]], 'meta' => ['nextCursor' => null]]),
        ]);
        $this->assertSame(1, app(ActivityImport::class)->fromWatchSource(7));
        $this->assertNull(PlaySession::sole()->user_id);
    }
}
