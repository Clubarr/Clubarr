<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Discovery;
use App\Services\RequestArtwork;
use App\Services\Requests;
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

    public function test_existing_direct_requests_get_posters_in_discovery_and_history(): void
    {
        $server = MediaServer::firstOrFail();
        $server->update(['request_settings' => ['movie' => ['url' => 'http://films.test', 'key' => 'arr-secret', 'profile' => 3, 'root' => '/library']]]);
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 562, 'arr_title_id' => 562, 'media_server_id' => $server->id, 'title' => 'Die Hard', 'status' => 'queued', 'cost' => 1]);
        Http::fake(['films.test/api/v3/movie*' => Http::response([['id' => 1, 'tmdbId' => 562, 'year' => 1988, 'images' => [['coverType' => 'poster', 'remoteUrl' => 'https://image.tmdb.org/t/p/original/die-hard.jpg']]]])]);

        $poster = route('filament.app.tmdb', ['file' => 'die-hard.jpg']);
        $item = app(Discovery::class)->popular($this->anna)['items'][0];
        $this->assertSame($poster, $item['poster']);
        $this->assertSame(1988, $item['year']);
        $this->assertSame($poster, app(Requests::class)->recent($this->anna)[0]['poster']);
        Http::assertSentCount(1);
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
        $this->assertSame($popular['items'][0]['poster'], app(RequestArtwork::class)->get('movie', 603)['poster']);
        Http::assertSentCount(1);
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

    public function test_the_requests_page_shares_the_title_details_address(): void
    {
        $this->actingAs($this->anna);

        // The page fills in the placeholders; the address must match the real route.
        $url = $this->studio('/requests', 'MemberRequests')->json('props.titleUrl');
        $this->assertSame(route('filament.app.studio.requests.title', ['type' => 'movie', 'id' => 603]), str_replace(['TITLE_TYPE', 'TITLE_ID'], ['movie', '603'], $url));
    }

    private function seerr(): void
    {
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.local', 'seerr_api_key' => 'sk']);
    }

    public function test_title_details_require_request_access(): void
    {
        $this->get('/requests/title/movie/603')->assertRedirect();

        // Seerr is not configured and no request destination exists: nothing to request.
        $this->actingAs($this->anna)->getJson('/requests/title/movie/603')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_title_details_mark_available_and_requested(): void
    {
        $this->seerr();
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        Http::fake([
            'seerr.local/api/v1/movie/603' => Http::response(['id' => 603, 'title' => 'The Matrix', 'releaseDate' => '1999-03-31', 'overview' => 'A hacker wakes up.', 'runtime' => 136,
                'genres' => [['id' => 28, 'name' => 'Action'], ['id' => 878, 'name' => 'Science Fiction']], 'posterPath' => '/abcde.jpg', 'mediaInfo' => ['status' => 5]]),
            'seerr.local/api/v1/tv/1399' => Http::response(['id' => 1399, 'name' => 'Dark', 'firstAirDate' => '2017-12-01', 'overview' => 'Time.', 'episodeRunTime' => [50], 'genres' => [], 'posterPath' => '/dark1.jpg']),
            'seerr.local/api/v1/movie/7' => Http::response(['id' => 7, 'title' => 'Other', 'releaseDate' => '2001-01-01', 'posterPath' => '/o7777.jpg']),
        ]);
        $this->requested($this->anna, 'tv', 1399, 'Dark');
        $this->requested($bob, 'movie', 7, 'Other');
        $this->actingAs($this->anna);

        $matrix = $this->getJson('/requests/title/movie/603')->assertOk()->json('title');
        $this->assertSame(['type' => 'movie', 'id' => 603, 'name' => 'The Matrix', 'year' => 1999, 'overview' => 'A hacker wakes up.',
            'poster' => route('filament.app.tmdb', ['file' => 'abcde.jpg']), 'genres' => ['Action', 'Science Fiction'], 'runtime' => 136,
            'status' => 'available', 'requested_by_me' => false], $matrix);

        $dark = $this->getJson('/requests/title/tv/1399')->assertOk()->json('title');
        $this->assertSame('requested', $dark['status']);
        $this->assertTrue($dark['requested_by_me']);
        $this->assertSame(50, $dark['runtime']);

        $other = $this->getJson('/requests/title/movie/7')->assertOk()->json('title');
        $this->assertSame('requestable', $other['status']);
        $this->assertFalse($other['requested_by_me']);
    }

    public function test_title_details_work_for_direct_radarr_requests(): void
    {
        $films = MediaServer::create([
            'name' => 'Films', 'url' => 'https://films-media.example.test', 'type' => ServerType::Jellyfin, 'api_key' => 'media-token', 'is_enabled' => true,
            'request_settings' => ['movie' => ['url' => 'http://films.test', 'key' => 'arr-secret', 'profile' => 3, 'root' => '/library']],
        ]);
        ServerAccount::create(['user_id' => $this->anna->id, 'media_server_id' => $films->id, 'remote_id' => 'jf-anna-films', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        $lookup = fn (int $id, string $title, string $poster) => ['tmdbId' => $id, 'title' => $title, 'year' => 1988, 'overview' => 'A cop in a tower.', 'runtime' => 132,
            'genres' => ['Action', 'Thriller'], 'images' => [['coverType' => 'poster', 'remoteUrl' => $poster]]];
        Http::fake([
            'films.test/api/v3/movie/lookup/tmdb*' => fn (Request $r) => Http::response(match ($r['tmdbId']) {
                '562', 562 => $lookup(562, 'Die Hard', 'https://image.tmdb.org/t/p/original/die-hard.jpg'),
                default => $lookup(1573, 'Die Hard 2', 'https://other.example.test/die-hard-2.jpg'),
            }),
            'films.test/api/v3/movie*' => Http::response([]),
            '*/Users/*/Items*' => Http::response(['Items' => []]),
            '*/Users/*' => Http::response(['Id' => 'jf', 'Policy' => ['IsDisabled' => false, 'IsAdministrator' => false]]),
        ]);
        $this->actingAs($this->anna);

        $first = $this->getJson('/requests/title/movie/562')->assertOk()->json('title');
        $this->assertSame(['type' => 'movie', 'id' => 562, 'name' => 'Die Hard', 'year' => 1988, 'overview' => 'A cop in a tower.',
            'poster' => route('filament.app.tmdb', ['file' => 'die-hard.jpg']), 'genres' => ['Action', 'Thriller'], 'runtime' => 132,
            'status' => 'requestable', 'requested_by_me' => false], $first);

        $request = new MediaRequest;
        $request->forceFill(['type' => 'movie', 'tmdb_id' => 562, 'arr_title_id' => 562, 'title' => 'Die Hard', 'user_id' => $this->anna->id, 'status' => 'requested', 'cost' => 1])->save();
        $mine = $this->getJson('/requests/title/movie/562')->assertOk()->json('title');
        $this->assertSame('requested', $mine['status']);
        $this->assertTrue($mine['requested_by_me']);

        // A poster on a host other than the allowed image hosts never reaches the browser.
        $this->assertNull($this->getJson('/requests/title/movie/1573')->assertOk()->json('title.poster'));
        $this->assertStringNotContainsString('arr-secret', (string) $this->getJson('/requests/title/movie/562')->getContent());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'films.test') && $r->header('X-Api-Key')[0] === 'arr-secret');
    }

    public function test_title_details_answer_404_for_an_unknown_title(): void
    {
        $this->seerr();
        Http::fake(['seerr.local/*' => Http::response(['message' => 'nope'], 404)]);

        $this->actingAs($this->anna)->getJson('/requests/title/movie/1')->assertNotFound();
    }

    public function test_title_details_are_safe_when_the_integration_fails(): void
    {
        $this->seerr();
        Http::fake(['seerr.local/*' => fn () => throw new \RuntimeException('secret-host-detail')]);

        $response = $this->actingAs($this->anna)->getJson('/requests/title/movie/603')->assertOk();
        $this->assertNull($response->json('title'));
        $this->assertSame('The request catalogue is currently unavailable. Try again in a moment.', $response->json('error'));
        $this->assertStringNotContainsString('secret-host-detail', $response->getContent());
    }

    public function test_title_details_never_return_outside_image_urls(): void
    {
        $this->seerr();
        Http::fake(['seerr.local/*' => Http::response(['id' => 5, 'title' => 'Evil', 'posterPath' => 'https://evil.example/x.jpg'])]);

        $this->assertNull($this->actingAs($this->anna)->getJson('/requests/title/movie/5')->assertOk()->json('title.poster'));
    }

    public function test_declined_and_cancelled_requests_do_not_make_a_title_popular(): void
    {
        $this->requested($this->anna, 'movie', 1, 'Arrival');
        $this->requested($this->anna, 'movie', 5, 'Declined One');
        $this->requested($this->anna, 'movie', 6, 'Cancelled One');
        MediaRequest::where('tmdb_id', 5)->update(['status' => 'declined']);
        MediaRequest::where('tmdb_id', 6)->update(['status' => 'cancelled']);

        $this->assertSame(['Arrival'], array_column(app(Discovery::class)->popular($this->anna)['items'], 'title'));
    }

    public function test_a_failing_seerr_is_not_asked_again_on_every_page_load(): void
    {
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.local', 'seerr_api_key' => 'sk']);
        Http::fake(['seerr.local/*' => Http::response('down', 500)]);

        app(Discovery::class)->popular($this->anna);
        $calls = count(Http::recorded());
        app(Discovery::class)->popular($this->anna);
        $this->assertSame($calls, count(Http::recorded()), 'the failure is remembered for a minute');

        $this->travel(61)->seconds();
        app(Discovery::class)->popular($this->anna);
        $this->assertGreaterThan($calls, count(Http::recorded()));
    }

    public function test_requests_saved_through_seerr_count_as_popular(): void
    {
        // Seerr requests are saved without a status; `status NOT IN (...)` left them out.
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 9, 'title' => 'Through Seerr']);

        $this->assertSame(['Through Seerr'], array_column(app(Discovery::class)->popular($this->anna)['items'], 'title'));
    }

    public function test_direct_series_requests_stay_separate_in_popular(): void
    {
        // Direct series are saved with tmdb_id 0 and their Sonarr id in arr_title_id.
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        foreach ([[$this->anna, 81189, 'Breaking Bad'], [$bob, 81189, 'Breaking Bad'], [$bob, 305288, 'Stranger Things']] as [$by, $tvdb, $title]) {
            $request = new MediaRequest;
            $request->forceFill(['type' => 'tv', 'tmdb_id' => 0, 'arr_title_id' => $tvdb, 'title' => $title, 'user_id' => $by->id, 'status' => 'queued', 'cost' => 1])->save();
        }

        $items = app(Discovery::class)->popular($this->anna)['items'];
        $this->assertSame([['Breaking Bad', 81189, 2], ['Stranger Things', 305288, 1]], array_map(fn ($i) => [$i['title'], $i['tmdb'], $i['members']], $items));
    }

    public function test_popular_keeps_tvdb_and_tmdb_series_with_the_same_number_separate(): void
    {
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $this->requested($this->anna, 'tv', 42, 'TMDB series');
        MediaRequest::create(['user_id' => $bob->id, 'type' => 'tv', 'tmdb_id' => 0, 'arr_title_id' => 42, 'title' => 'TVDB series', 'status' => 'queued', 'cost' => 1]);
        $this->requested($this->anna, 'movie', 42, 'Shared movie');
        MediaRequest::create(['user_id' => $bob->id, 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42, 'title' => 'Shared movie', 'status' => 'queued', 'cost' => 1]);

        $items = collect(app(Discovery::class)->popular($this->anna)['items'])->keyBy('title');
        $this->assertCount(3, $items);
        $this->assertSame(['tmdb', 1], [$items['TMDB series']['idKind'], $items['TMDB series']['members']]);
        $this->assertSame(['tvdb', 1], [$items['TVDB series']['idKind'], $items['TVDB series']['members']]);
        $this->assertSame(['tmdb', 2], [$items['Shared movie']['idKind'], $items['Shared movie']['members']]);
        Http::assertNothingSent();
    }

    public function test_title_details_reject_stale_tvdb_identity_before_contacting_seerr(): void
    {
        $this->seerr();
        $this->actingAs($this->anna)->getJson('/requests/title/tv/42?idKind=tvdb')->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_title_details_reject_stale_tmdb_series_identity_before_contacting_sonarr(): void
    {
        MediaServer::firstOrFail()->update(['request_settings' => ['tv' => ['url' => 'http://series.test', 'key' => 'arr-secret', 'profile' => 3, 'root' => '/library']]]);
        app(SiteSettings::class)->set(['request_provider' => 'arr']);
        $this->actingAs($this->anna)->getJson('/requests/title/tv/42?idKind=tmdb')->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_direct_history_keeps_the_original_series_identifier_kind_after_mode_switch(): void
    {
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'tv', 'tmdb_id' => 0, 'arr_title_id' => 42, 'title' => 'TVDB series', 'status' => 'queued', 'cost' => 1]);
        $this->seerr();
        $history = app(Requests::class)->recent($this->anna, includeSeerr: false);
        $this->assertSame('TVDB series', $history[0]['title']);
        $this->assertSame(42, $history[0]['tmdb']);
        $this->assertSame('tvdb', $history[0]['idKind']);
        Http::assertNothingSent();
    }

    public function test_a_declined_or_cancelled_request_does_not_mark_the_title_as_mine_and_partial_is_its_own_state(): void
    {
        $this->seerr();
        Http::fake([
            'seerr.local/api/v1/movie/7' => Http::response(['id' => 7, 'title' => 'Other', 'releaseDate' => '2001-01-01']),
            'seerr.local/api/v1/tv/1399' => Http::response(['id' => 1399, 'name' => 'Dark', 'firstAirDate' => '2017-12-01', 'mediaInfo' => ['status' => 4]]),
        ]);
        $this->requested($this->anna, 'movie', 7, 'Other');
        MediaRequest::where('tmdb_id', 7)->update(['status' => 'declined']);
        $this->actingAs($this->anna);

        $other = $this->getJson('/requests/title/movie/7')->assertOk()->json('title');
        $this->assertSame(['requestable', false], [$other['status'], $other['requested_by_me']]);
        $this->assertSame('partial', $this->getJson('/requests/title/tv/1399')->assertOk()->json('title.status'));
        $this->getJson('/requests/title/movie/99999999999999999999')->assertNotFound();
    }
}
