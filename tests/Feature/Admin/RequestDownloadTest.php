<?php

namespace Tests\Feature\Admin;

use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function server(): MediaServer
    {
        return MediaServer::create([
            'name' => 'Films', 'url' => 'https://media.example.test', 'type' => ServerType::Jellyfin,
            'api_key' => 'private-media-token', 'is_enabled' => true,
            'request_settings' => ['movie' => ['url' => 'http://films.test', 'key' => 'private-arr-token', 'profile' => 3, 'root' => '/library']],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
    }

    public function test_live_download_observation_matches_provider_record_and_omits_raw_metadata(): void
    {
        $server = $this->server();
        $member = User::factory()->create();
        $entry = $member->mediaRequests()->create([
            'title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42,
            'media_server_id' => $server->id, 'status' => 'processing', 'cost' => 1,
        ]);
        Http::preventStrayRequests()->fake([
            'films.test/api/v3/movie?*' => Http::response([['id' => 9, 'tmdbId' => 42]]),
            'films.test/api/v3/queue?*' => Http::response(['totalRecords' => 3, 'records' => [
                ['movieId' => 9, 'status' => 'downloading', 'size' => 100, 'sizeleft' => 25, 'errorMessage' => 'private-download-path'],
                ['movieId' => 9, 'status' => 'queued'],
                ['movieId' => 42, 'status' => 'downloading', 'size' => 100, 'sizeleft' => 0],
            ]]),
        ]);
        $url = '/admin/request-queue/'.$entry->id;
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->studio($url, 'AdminRequestDetail')->assertJsonPath('props.detail.downloadUrl', url($url.'/download'));
        Http::assertNothingSent();
        $this->getJson($url.'/download')->assertOk()
            ->assertJsonPath('state', 'observed')->assertJsonPath('items.0.percent', 75)
            ->assertJsonPath('items.1.percent', null)->assertJsonCount(2, 'items')
            ->assertDontSee('private-download-path')->assertDontSee('private-arr-token');
        $this->assertDatabaseHas('media_requests', ['id' => $entry->id, 'status' => 'processing']);
    }

    public function test_no_matching_queue_entry_is_not_completion_and_members_cannot_read_it(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $server = $this->server();
        $member = User::factory()->create();
        $entry = $member->mediaRequests()->create([
            'title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42,
            'media_server_id' => $server->id, 'status' => 'processing', 'cost' => 1,
        ]);
        Http::preventStrayRequests()->fake([
            'films.test/api/v3/movie?*' => Http::response([['id' => 9, 'tmdbId' => 42]]),
            'films.test/api/v3/queue?*' => Http::response(['totalRecords' => 120, 'records' => []]),
        ]);
        $url = '/admin/request-queue/'.$entry->id.'/download';
        $this->actingAs($member)->getJson($url)->assertForbidden();
        Http::assertNothingSent();
        $this->actingAs($admin)->getJson($url)->assertOk()
            ->assertJsonPath('state', 'not_observed')->assertJsonPath('more', true)->assertJsonCount(0, 'items');
        $server->update(['is_enabled' => false]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_invalid_configured_arr_address_is_a_safe_unavailable_response(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $server = $this->server();
        $server->update(['request_settings' => ['movie' => ['url' => 'invalid-private-address', 'key' => 'private-arr-token', 'profile' => 3, 'root' => '/library']]]);
        $member = User::factory()->create();
        $entry = $member->mediaRequests()->create([
            'title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42,
            'media_server_id' => $server->id, 'status' => 'processing', 'cost' => 1,
        ]);
        Http::fake();
        $this->actingAs($admin)->getJson('/admin/request-queue/'.$entry->id.'/download')
            ->assertStatus(503)->assertJsonPath('message', 'Could not read the download queue from Arr.')
            ->assertDontSee('invalid-private-address')->assertDontSee('private-arr-token');
        Http::assertNothingSent();
        $this->assertDatabaseHas('media_requests', ['id' => $entry->id, 'status' => 'processing']);
    }

    public function test_external_request_does_not_offer_download_observation(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $entry = $member->mediaRequests()->create([
            'title' => 'External film', 'type' => 'movie', 'tmdb_id' => 42, 'seerr_request_id' => 9,
        ]);
        Http::fake();
        $url = '/admin/request-queue/'.$entry->id;
        $this->actingAs($admin)->studio($url, 'AdminRequestDetail')->assertJsonPath('props.detail.downloadUrl', null);
        $this->getJson($url.'/download')->assertNotFound();
        Http::assertNothingSent();
    }
}
