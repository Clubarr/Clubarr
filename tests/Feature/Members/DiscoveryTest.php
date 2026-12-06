<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Discovery;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Discover: popular and upcoming titles from real sources only, leading into the existing request flow. */
class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->anna->forceFill(['access_expires_at' => now()->addMonth(), 'request_limit' => 3, 'seerr_access' => true])->save();
        ServerAccount::create(['user_id' => $this->anna->id, 'media_server_id' => $server->id, 'remote_id' => 'jf-anna', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
    }

    private function requested(User $by, string $type, int $tmdb, string $title, string $when = '-3 days'): void
    {
        $request = new MediaRequest;
        $request->forceFill(['type' => $type, 'tmdb_id' => $tmdb, 'title' => $title, 'user_id' => $by->id, 'status' => 'requested', 'cost' => 1, 'created_at' => now()->modify($when)])->save();
    }

    public function test_popular_comes_from_club_requests_without_seerr(): void
    {
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $this->requested($this->anna, 'movie', 1, 'Arrival');
        $this->requested($bob, 'movie', 1, 'Arrival');
        $this->requested($bob, 'tv', 2, 'Severance');
        $this->requested($bob, 'movie', 3, 'Old News', '-200 days');

        $popular = app(Discovery::class)->popular($this->anna);
        $this->assertSame('club', $popular['source']);
        $this->assertSame(['Arrival', 'Severance'], array_column($popular['items'], 'title'));
        $this->assertSame(2, $popular['items'][0]['members']);
        $this->assertSame('movie', $popular['items'][0]['type']);
        Http::assertNothingSent();
    }

    public function test_popular_uses_seerr_trending_with_posters_through_clubarr(): void
    {
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.local', 'seerr_api_key' => 'sk']);
        Http::fake(['seerr.local/api/v1/discover/trending*' => Http::response(['results' => [
            ['id' => 603, 'mediaType' => 'movie', 'title' => 'The Matrix', 'releaseDate' => '1999-03-31', 'posterPath' => '/abcde.jpg', 'mediaInfo' => ['status' => 5]],
            ['id' => 99, 'mediaType' => 'person', 'name' => 'Someone'],
            ['id' => 1399, 'mediaType' => 'tv', 'name' => 'Dark', 'firstAirDate' => '2017-12-01', 'posterPath' => 'https://evil.example/x.jpg'],
        ]])]);

        $popular = app(Discovery::class)->popular($this->anna);
        $this->assertSame('seerr', $popular['source']);
        $this->assertSame(['The Matrix', 'Dark'], array_column($popular['items'], 'title'));
        $this->assertSame(route('filament.app.tmdb', ['file' => 'abcde.jpg']), $popular['items'][0]['poster']);
        $this->assertNull($popular['items'][1]['poster']);
        $this->assertSame('available', $popular['items'][0]['state']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/discover/trending') && $r->header('X-Api-Key')[0] === 'sk');
    }

    public function test_a_failing_seerr_falls_back_to_the_club(): void
    {
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.local', 'seerr_api_key' => 'sk']);
        Http::fake(['seerr.local/*' => Http::response('down', 500)]);
        $this->requested($this->anna, 'movie', 1, 'Arrival');

        $popular = app(Discovery::class)->popular($this->anna);
        $this->assertSame('club', $popular['source']);
        $this->assertSame('Arrival', $popular['items'][0]['title']);
    }

    public function test_sections_absent_when_nothing_is_configured(): void
    {
        $this->assertSame(['source' => 'club', 'items' => []], app(Discovery::class)->popular($this->anna));
        $this->assertSame([], app(Discovery::class)->upcoming($this->anna));
    }

    public function test_members_without_request_access_get_no_discover_section(): void
    {
        $this->actingAs($this->anna);
        // No Seerr and no request destination: the requests page has nothing to request, so nothing to discover.
        $this->studio('/requests', 'MemberRequests')->assertJsonPath('props.discover', null);
    }
}
