<?php

namespace Tests\Feature\Integrations;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Integrations\ArrRequests;
use App\Integrations\IntegrationEngine;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\User;
use App\Notifications\RequestedMediaReady;
use App\Services\RequestArtwork;
use App\Services\Requests;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DirectRequestsTest extends TestCase
{
    use RefreshDatabase;

    private function server(string $name, string $type = 'tv'): MediaServer
    {
        return MediaServer::query()->create([
            'name' => $name, 'url' => 'https://media.example.test', 'type' => ServerType::Jellyfin,
            'api_key' => 'media-token', 'is_enabled' => true,
            'request_settings' => [$type => ['url' => 'http://'.strtolower($name).'.test', 'key' => 'arr-secret', 'profile' => 3, 'root' => '/library']],
        ]);
    }

    private function member(MediaServer ...$servers): User
    {
        $member = User::factory()->create(['seerr_access' => true, 'request_limit' => 5]);
        foreach ($servers as $server) {
            $member->serverAccounts()->create(['media_server_id' => $server->id, 'status' => AccountStatus::Active]);
        }

        return $member;
    }

    private function inertia(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/requests')) ?? '',
        ];
    }

    public function test_request_catalogues_show_provider_posters_and_ignore_other_image_hosts(): void
    {
        User::factory()->create(['is_admin' => true]);
        $films = $this->server('Films', 'movie');
        $series = $this->server('Series');
        $member = $this->member($films, $series);
        Http::preventStrayRequests()->fake([
            'films.test/api/v3/movie/lookup?*' => Http::response([
                ['tmdbId' => 562, 'title' => 'Die Hard', 'images' => [['coverType' => 'poster', 'remoteUrl' => 'https://image.tmdb.org/t/p/original/die-hard.jpg']]],
                ['tmdbId' => 1573, 'title' => 'Die Hard 2', 'images' => [['coverType' => 'poster', 'remoteUrl' => 'https://other.example.test/die-hard-2.jpg']]],
            ]),
            'films.test/api/v3/movie' => Http::response([['tmdbId' => 562, 'hasFile' => true]]),
            'series.test/api/v3/series/lookup?*' => Http::response([
                ['tvdbId' => 501, 'title' => 'Example Series', 'images' => [['coverType' => 'poster', 'remoteUrl' => 'https://artworks.thetvdb.com/banners/series/501/posters/example.jpg']]],
                ['tvdbId' => 502, 'title' => 'Complete Series'],
                ['tvdbId' => 503, 'title' => 'Upcoming Series'],
            ]),
            'series.test/api/v3/series' => Http::response([
                ['tvdbId' => 501, 'seasons' => [['seasonNumber' => 1, 'statistics' => ['totalEpisodeCount' => 5, 'episodeFileCount' => 2]]]],
                ['tvdbId' => 502, 'seasons' => [
                    ['seasonNumber' => 0, 'statistics' => ['totalEpisodeCount' => 2, 'episodeFileCount' => 0]],
                    ['seasonNumber' => 1, 'statistics' => ['totalEpisodeCount' => 5, 'episodeFileCount' => 5]],
                ]],
            ]),
            'image.tmdb.org/t/p/w300/die-hard.jpg' => Http::response('film-poster', 200, ['Content-Type' => 'image/jpeg']),
            'artworks.thetvdb.com/banners/series/501/posters/example.jpg' => Http::response('series-poster', 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $this->actingAs($member);
        $this->studio('/requests?search=Die+Hard&target='.$films->id.'&type=movie', 'MemberRequests', 'catalog')
            ->assertJsonPath('props.catalog.results.0.poster', route('filament.app.tmdb', 'die-hard.jpg'))
            ->assertJsonPath('props.catalog.results.0.state', 'available')
            ->assertJsonPath('props.catalog.results.1.poster', null)
            ->assertJsonPath('props.catalog.results.1.state', 'none')->assertDontSee('other.example.test');
        $this->studio('/requests?search=Example&target='.$series->id.'&type=tv', 'MemberRequests', 'catalog')
            ->assertJsonPath('props.catalog.results.0.idKind', 'tvdb')
            ->assertJsonPath('props.catalog.results.0.poster', route('filament.app.tvdb', 'series/501/posters/example.jpg'))
            ->assertJsonPath('props.catalog.results.0.state', 'partial')
            ->assertJsonPath('props.catalog.results.1.state', 'available')
            ->assertJsonPath('props.catalog.results.2.state', 'none');
        $calls = count(Http::recorded());
        $this->assertSame(route('filament.app.tmdb', 'die-hard.jpg'), app(RequestArtwork::class)->get('movie', 562, $films, true)['poster']);
        $this->assertSame(route('filament.app.tvdb', 'series/501/posters/example.jpg'), app(RequestArtwork::class)->get('tv', 501, $series, true)['poster']);
        Http::assertSentCount($calls);
        $this->get('/tmdb/die-hard.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertSee('film-poster');
        $this->get('/tvdb/series/501/posters/example.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertSee('series-poster');
    }

    public function test_a_season_charges_only_missing_aired_episodes_and_returns_the_unfulfilled_units_at_the_deadline(): void
    {
        User::factory()->create(['is_admin' => true]);
        $this->travelTo(now()->startOfDay());
        app(SiteSettings::class)->set(['request_expiry_days' => '2']);
        $series = ['id' => 12, 'title' => 'Example Series', 'tvdbId' => 501];
        $found = [1];
        $episodeRows = function () use (&$found): array {
            return array_map(fn (int $number) => [
                'id' => $number + 100, 'seasonNumber' => 1, 'episodeNumber' => $number,
                'airDate' => $number === 6 ? now()->addMonth()->toDateString() : now()->subDay()->toDateString(),
                'hasFile' => in_array($number, $found, true),
            ], range(1, 6));
        };
        Http::preventStrayRequests();
        Http::fake([
            'cinema.test/api/v3/series?*' => Http::response([$series]),
            'cinema.test/api/v3/series' => Http::response([$series]),
            'cinema.test/api/v3/series/lookup?*' => Http::response([$series]),
            'cinema.test/api/v3/episode?*' => fn () => Http::response($episodeRows()),
            'cinema.test/api/v3/episode/monitor' => Http::response([]),
            'cinema.test/api/v3/command' => Http::response(['id' => 12], 201),
        ]);
        $server = $this->server('Cinema');
        $other = $this->server('Other');
        $member = $this->member($server);
        $data = ['target' => $server->id, 'type' => 'tv', 'tmdb' => 501, 'season' => 1, 'cost' => 4];
        $this->actingAs($member)->get('/requests?search=Example', $this->inertia())
            ->assertOk()->assertJsonCount(1, 'props.targets')->assertJsonPath('props.targets.0.name', 'Cinema')
            ->assertJsonPath('props.remaining', 5)->assertDontSee('arr-secret')->assertDontSee('cinema.test');
        $this->get('/requests?search=Example', $this->inertia() + [
            'X-Inertia-Partial-Component' => 'MemberRequests', 'X-Inertia-Partial-Data' => 'catalog',
        ])->assertOk()->assertJsonPath('props.catalog.results.0.title', 'Example Series');
        $quote = fn (int $target) => '/requests/quote?'.http_build_query(['target' => $target, 'type' => 'tv', 'tmdb' => 501]);
        $this->getJson($quote($server->id))->assertOk()->assertJsonPath('seasons.0', ['number' => 1, 'cost' => 4, 'episodes' => [2, 3, 4, 5]]);
        $this->getJson($quote($other->id))->assertForbidden();
        $this->post('/requests', array_replace($data, ['target' => $other->id]))->assertForbidden();
        $this->post('/requests', array_replace($data, ['cost' => 1]))->assertSessionHasErrors('request');
        $this->assertDatabaseCount('media_requests', 0);
        $this->post('/requests', $data)->assertRedirect()
            ->assertSessionHas('inertia.flash_data.requestCreated');
        $request = MediaRequest::query()->sole();
        $this->assertSame([2, 3, 4, 5], $request->episode_numbers);
        $this->assertSame(1, app(Requests::class)->remaining($member));
        $catalog = '/requests?search=Example&type=tv';
        $nextMember = $this->member($server);
        $this->actingAs($nextMember);
        $this->studio($catalog, 'MemberRequests', 'catalog')
            ->assertJsonPath('props.catalog.results.0.state', 'queued');
        $this->getJson($quote($server->id))->assertJsonCount(0, 'seasons')->assertJsonPath('state', 'queued');
        $this->post('/requests', array_replace($data, ['cost' => 1, 'episodes' => [4]]))->assertSessionHasErrors('request');
        $this->assertSame(5, app(Requests::class)->remaining($nextMember));
        $this->actingAs($member);
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'PUT'
            && $request->url() === 'http://cinema.test/api/v3/episode/monitor'
            && $request['episodeIds'] === [102, 103, 104, 105] && $request->hasHeader('X-Api-Key', 'arr-secret'));
        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'POST'
            && $request->url() === 'http://cinema.test/api/v3/command' && $request['name'] === 'EpisodeSearch');
        $found = [1, 2, 3];
        $this->travel(15)->minutes();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->assertSame('partial', $request->fresh()->status);
        $this->studio('/requests', 'MemberRequests', 'history')
            ->assertJsonPath('props.history.0.episodes.0', ['number' => 2, 'status' => 'imported'])
            ->assertJsonPath('props.history.0.episodes.2', ['number' => 4, 'status' => 'pending']);

        $this->travel(2)->days();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->assertSame('expired', $request->fresh()->status);
        $this->assertSame(2, $request->fresh()->refunded_units);
        $this->studio('/requests', 'MemberRequests', 'history')
            ->assertJsonPath('props.history.0.episodes.2', ['number' => 4, 'status' => 'refunded']);
        $this->assertSame(3, app(Requests::class)->remaining($member));
        $this->assertDatabaseCount('media_requests', 1);
        $this->getJson($quote($server->id))->assertJsonPath('seasons.0.episodes', [4, 5]);
        $this->post('/requests', array_replace($data, ['cost' => 1, 'episodes' => [6]]))->assertSessionHasErrors('request');
        $this->post('/requests', array_replace($data, ['cost' => 1, 'episodes' => [5]]))->assertRedirect();
        $this->studio($catalog, 'MemberRequests', 'catalog')
            ->assertJsonPath('props.catalog.results.0.inProgress', true);
        $this->getJson($quote($server->id))->assertJsonPath('seasons.0.episodes', [4])->assertJsonPath('inProgress', true);
        $single = MediaRequest::latest('id')->firstOrFail();
        $this->assertSame([5], $single->episode_numbers);
        $this->assertSame(2, app(Requests::class)->remaining($member));
        $found = [1, 2, 3, 4, 5];
        $this->studio($catalog, 'MemberRequests', 'catalog')
            ->assertJsonPath('props.catalog.results.0.state', 'aired_available')
            ->assertJsonPath('props.catalog.results.0.inProgress', false);
        $this->getJson($quote($server->id))
            ->assertJsonCount(0, 'seasons')->assertJsonPath('state', 'aired_available');
    }

    public function test_shared_catalogue_checks_only_one_arr_source_and_fetches_playback_separately(): void
    {
        User::factory()->create(['is_admin' => true]);
        $one = $this->server('One', 'movie');
        $two = $this->server('Two', 'movie');
        $other = $this->server('Private', 'movie');
        $member = $this->member($one, $two);
        $member->serverAccounts()->where('media_server_id', $one->id)->update(['remote_id' => 'one-viewer']);
        $member->serverAccounts()->where('media_server_id', $two->id)->update(['remote_id' => 'two-viewer']);
        $title = ['tmdbId' => 562, 'title' => 'Die Hard'];
        Http::preventStrayRequests()->fake([
            'one.test/api/v3/movie/lookup?*' => Http::response([$title]),
            'one.test/api/v3/movie' => Http::response([]),
            'media.example.test/Users/one-viewer' => Http::response([
                'Id' => 'one-viewer', 'Policy' => ['IsDisabled' => false, 'IsAdministrator' => false],
            ]),
            'media.example.test/Users/two-viewer' => Http::response([
                'Id' => 'two-viewer', 'Policy' => ['IsDisabled' => false, 'IsAdministrator' => false],
            ]),
            'media.example.test/Users/one-viewer/Items?*' => Http::response(['Items' => [
                ['Id' => 'film-1', 'Name' => 'Die Hard', 'Type' => 'Movie', 'ProviderIds' => ['Tmdb' => '562'], 'MediaSources' => [['Id' => 'file']]],
            ]]),
            'media.example.test/Users/two-viewer/Items?*' => Http::response(['Items' => [
                ['Id' => 'film-2', 'Name' => 'Die Hard', 'Type' => 'Movie', 'ProviderIds' => ['Tmdb' => '563'], 'MediaSources' => [['Id' => 'file']]],
            ]]),
        ]);

        $this->actingAs($member);
        $this->studio('/requests?search=Die+Hard&target='.$two->id, 'MemberRequests')
            ->assertJsonPath('props.target', $one->id)->assertJsonMissingPath('props.catalog')->assertJsonMissingPath('props.playback');
        $this->studio('/requests?search=Die+Hard&target='.$two->id, 'MemberRequests', 'catalog')
            ->assertJsonPath('props.catalog.results.0.title', 'Die Hard');
        Http::assertSentCount(2);
        $this->studio('/requests?search=Die+Hard&target='.$two->id, 'MemberRequests', 'playback')
            ->assertJsonCount(1, 'props.playback.562')
            ->assertJsonPath('props.playback.562.0.watch', 'https://media.example.test/web/index.html#/details?id=film-1')
            ->assertDontSee($other->name);
    }

    public function test_only_full_admins_can_see_download_errors_and_ask_arr_to_recheck(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $server = $this->server('Cinema', 'movie');
        $member = $this->member($server);
        $url = '/admin/request-queue/'.$server->id.'/movie';
        $entry = $member->mediaRequests()->create([
            'type' => 'movie', 'title' => 'Queued film', 'tmdb_id' => 101, 'arr_title_id' => 101, 'media_server_id' => $server->id,
            'cost' => 1, 'status' => 'queued', 'last_error' => 'send', 'expires_at' => now()->addDay(), 'next_check_at' => now()->addHour(),
        ]);
        $retryUrl = '/admin/request-queue/'.$entry->id.'/retry';
        Http::preventStrayRequests()->fake([
            'cinema.test/api/v3/queue?*' => Http::response(['records' => [
                ['title' => 'Needs attention', 'trackedDownloadStatus' => 'warning', 'trackedDownloadState' => 'importFailed',
                    'statusMessages' => [['messages' => ['No files found for import']]]],
                ['title' => 'Ordinary download', 'status' => 'downloading'],
            ], 'totalRecords' => 2]),
            'cinema.test/api/v3/command' => Http::response([], 201),
        ]);
        $this->actingAs($member)->getJson($url)->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->post($retryUrl)->assertForbidden();
        Http::assertNothingSent();

        $this->flushSession()->actingAs($admin)->getJson($url)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.detail.0', 'No files found for import');
        $this->postJson($url)->assertAccepted();
        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'POST' && $request['name'] === 'RefreshMonitoredDownloads');
        $this->from('/admin/request-queue')->post($retryUrl)->assertRedirect('/admin/request-queue');
        $this->assertTrue($entry->fresh()->next_check_at->lte(now()));
        $this->assertDatabaseCount('media_requests', 1);
        $this->assertSame(4, app(Requests::class)->remaining($member));
    }

    public function test_retried_submission_can_be_confirmed_and_does_not_consume_quota_twice(): void
    {
        User::factory()->create(['is_admin' => true]);
        $server = $this->server('Cinema', 'movie');
        $member = $this->member($server);
        $other = $this->member($server);
        $key = str_repeat('a', 32);
        $receipt = '/requests/submissions/'.$key;
        $payload = ['target' => $server->id, 'type' => 'movie', 'tmdb' => 601, 'season' => 0, 'cost' => 1, 'submission_key' => $key];
        Http::preventStrayRequests()->fake(['cinema.test/api/v3/movie?*' => Http::response([
            ['id' => 18, 'tmdbId' => 601, 'title' => 'Example Film', 'hasFile' => false],
        ])]);

        $this->actingAs($member)->getJson($receipt)->assertOk()->assertJsonPath('request', null);
        $this->post('/requests', $payload)->assertRedirect();
        $this->post('/requests', $payload)->assertRedirect();
        $this->postJson('/requests', array_replace($payload, ['tmdb' => 602]))->assertUnprocessable()->assertJsonValidationErrors('request');
        $saved = MediaRequest::query()->sole();
        $this->getJson($receipt)->assertOk()->assertJsonPath('request.status', 'queued')
            ->assertJsonPath('request.anchor', 'request-'.$saved->id);
        $this->assertSame(4, app(Requests::class)->remaining($member));
        Http::assertSentCount(1);

        $this->flushSession()->actingAs($other)->getJson($receipt)->assertOk()->assertJsonPath('request', null);
    }

    public function test_catalogue_and_history_are_loaded_explicitly_and_catalogue_failures_are_safe_to_display(): void
    {
        User::factory()->create(['is_admin' => true]);
        $server = $this->server('Cinema', 'movie');
        Http::preventStrayRequests()->fake(['cinema.test/api/v3/movie/lookup?*' => fn () => throw new \RuntimeException('private diagnostic')]);

        $this->actingAs($this->member($server));
        // Only the discovery rails load by themselves after the page; the catalogue and history never do.
        $this->studio('/requests?search=Example', 'MemberRequests')
            ->assertJsonPath('deferredProps', ['discover' => ['discover']])
            ->assertJsonMissingPath('props.catalog')
            ->assertJsonMissingPath('props.history');
        $this->studio('/requests?search=Example', 'MemberRequests', 'catalog')
            ->assertOk()
            ->assertJsonPath('props.catalog.results', [])
            ->assertJsonPath('props.catalog.error', 'The request catalogue is currently unavailable. Try again in a moment.')
            ->assertDontSee('private diagnostic');
    }

    public function test_shared_requests_use_one_connection_and_confirm_playback_on_another_server(): void
    {
        User::factory()->create(['is_admin' => true]);
        $one = $this->server('One', 'movie');
        $two = $this->server('Two', 'movie');
        $member = $this->member($one);
        $member->serverAccounts()->where('media_server_id', $one->id)->firstOrFail()->update(['remote_id' => 'member-two']);
        app(SiteSettings::class)->set(['mail_enabled' => '1', 'request_movie_server' => (string) $two->id]);
        Notification::fake();
        $movie = ['id' => 18, 'tmdbId' => 601, 'title' => 'Example Film'];
        $ready = false;
        $libraryReady = false;
        Http::preventStrayRequests();
        Http::fake([
            'two.test/api/v3/movie?*' => function () use ($movie, &$ready) {
                return Http::response([$movie + ['monitored' => true, 'hasFile' => $ready]]);
            },
            'two.test/api/v3/command' => Http::response(['id' => 23], 201),
            'media.example.test/Users/member-two' => Http::response(['Id' => 'member-two', 'Policy' => ['IsDisabled' => false, 'IsAdministrator' => false]]),
            'media.example.test/Users/member-two/Items?*' => function () use (&$libraryReady) {
                return Http::response(['Items' => [['Id' => 'j1', 'Type' => 'Movie', 'ProviderIds' => ['Tmdb' => $libraryReady ? '601' : '602'], 'MediaSources' => [['Id' => 'file1']]]]]);
            },
        ]);
        $this->actingAs($member)->get('/requests', $this->inertia())
            ->assertOk()->assertJsonCount(1, 'props.targets')->assertJsonPath('props.target', $two->id);
        $this->post('/requests', ['target' => $one->id, 'type' => 'movie', 'tmdb' => 601, 'season' => 0, 'cost' => 1])->assertForbidden();
        $this->post('/requests', ['target' => $two->id, 'type' => 'movie', 'tmdb' => 601, 'season' => 0, 'cost' => 1, 'email' => true])
            ->assertRedirect('/requests?target='.$two->id.'&type=movie');
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'http://two.test/api/v3/command'
            && $request['name'] === 'MoviesSearch' && $request['movieIds'] === [18]);
        $ready = true;
        $this->travel(15)->minutes();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $saved = MediaRequest::query()->sole();
        $this->assertSame('available', $saved->status);
        $this->assertSame($two->id, $saved->media_server_id);
        $this->assertSame(4, app(Requests::class)->remaining($member));
        $this->studio('/', 'MemberHome')->assertJsonPath('props.requestQuota', ['limit' => 5, 'remaining' => 4, 'canSubmit' => true]);
        $this->studio('/', 'MemberHome', 'recentRequests')->assertJsonPath('props.recentRequests.0.status', 'imported')
            ->assertJsonPath('props.recentRequests.0.watch', null);
        Notification::assertNothingSent();

        $libraryReady = true;
        $this->travel(61)->minutes();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        Notification::assertSentToTimes($member, RequestedMediaReady::class, 1);
        $this->studio('/', 'MemberHome')->assertJsonPath('props.readyRequests', 1);
        $this->studio('/', 'MemberHome', 'recentRequests')->assertJsonPath('props.recentRequests.0.title', 'Example Film')
            ->assertJsonPath('props.recentRequests.0.status', 'available')->assertJsonPath('props.recentRequests.0.server', 'One')
            ->assertJsonPath('props.recentRequests.0.watch', $one->watchUrl());

        $member->mediaRequests()->create(['type' => 'movie', 'tmdb_id' => 601, 'arr_title_id' => 601, 'title' => $movie['title'],
            'media_server_id' => $one->id, 'server_name' => $one->name, 'cost' => 1, 'status' => 'queued']);
        $this->studio('/requests', 'MemberRequests', 'history')->assertJsonCount(2, 'props.history');
        $this->studio('/requests?historyServer='.$two->id, 'MemberRequests', 'history')->assertJsonCount(1, 'props.history')
            ->assertJsonPath('props.history.0.server', 'One');
        $other = $this->member($two);
        $this->actingAs($other)->post('/requests/'.$saved->id.'/read')->assertNotFound();
        $this->actingAs($member)->post('/requests/'.$saved->id.'/read')->assertRedirect();
        $this->studio('/', 'MemberHome')->assertJsonPath('props.readyRequests', 0);
    }

    public function test_a_show_can_be_requested_before_sonarr_has_loaded_its_episodes(): void
    {
        User::factory()->create(['is_admin' => true]);
        $server = $this->server('Cinema');
        $member = $this->member($server);
        $added = false;
        $lookedUp = ['title' => 'New Series', 'tvdbId' => 999, 'seasons' => [['seasonNumber' => 1, 'monitored' => true]]];
        $record = $lookedUp + ['id' => 14];
        $episode = ['seasonNumber' => 1, 'episodeNumber' => 2, 'airDate' => now()->subDay()->toDateString()];
        Http::preventStrayRequests();
        Http::fake(function (ClientRequest $request) use (&$added, $record, $lookedUp, $episode) {
            $url = $request->url();
            if ($url === 'https://skyhook.sonarr.tv/v1/tvdb/shows/en/999') {
                $this->assertFalse($request->hasHeader('X-Api-Key'));

                return Http::response(['episodes' => [$episode]]);
            }
            if (str_starts_with($url, 'http://cinema.test/api/v3/series?')) {
                return Http::response($added ? [$record] : []);
            }
            if (str_starts_with($url, 'http://cinema.test/api/v3/series/lookup?')) {
                return Http::response([$lookedUp]);
            }
            if ($url === 'http://cinema.test/api/v3/series' && $request->method() === 'POST') {
                $this->assertSame('/library', $request['rootFolderPath']);
                $this->assertSame('none', $request['addOptions']['monitor']);
                $added = true;

                return Http::response($record, 201);
            }
            if (str_starts_with($url, 'http://cinema.test/api/v3/episode?')) {
                return Http::response([$episode + ['id' => 105]]);
            }
            if ($url === 'http://cinema.test/api/v3/episode/monitor' || $url === 'http://cinema.test/api/v3/command') {
                $this->assertSame([105], $request['episodeIds']);

                return Http::response(['id' => 201]);
            }

            return null;
        });
        $this->actingAs($member)->post('/requests', ['target' => $server->id, 'type' => 'tv', 'tmdb' => 999, 'season' => 1, 'cost' => 1, 'episodes' => [2]])
            ->assertRedirect('/requests?target='.$server->id.'&type=tv')->assertSessionHasNoErrors();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->assertSame('processing', MediaRequest::query()->sole()->status);
    }

    public function test_only_full_admins_can_select_a_profile_and_save_an_encrypted_connection(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $server = $this->server('Other');
        Http::preventStrayRequests();
        Http::fake([
            'radarr.test/api/v3/system/status' => Http::response(['appName' => 'Radarr', 'version' => '5']),
            'radarr.test/api/v3/qualityprofile' => Http::response([['id' => 8, 'name' => 'HD']]),
            'radarr.test/api/v3/rootfolder' => Http::response([['path' => '/movies']]),
        ]);
        $path = '/admin/request-settings/'.$server->id;
        $data = ['type' => 'movie', 'enabled' => true, 'url' => 'http://radarr.test', 'key' => 'test-key', 'profile' => 8, 'root' => '/movies'];
        $this->actingAs($moderator)->postJson($path.'/options', $data)->assertForbidden();
        $this->post($path, $data)->assertForbidden();
        $this->actingAs($admin)->postJson($path.'/options', $data)->assertOk()
            ->assertJsonPath('profiles.0.name', 'HD')->assertJsonPath('roots.0', '/movies');
        $this->post($path, $data)->assertRedirect('/admin/request-settings');
        $server->refresh();
        $this->assertSame('test-key', $server->request_settings['movie']['key']);
        $this->assertStringNotContainsString('test-key', $server->getRawOriginal('request_settings'));
        $this->get('/admin/request-settings', $this->inertia())->assertOk()->assertDontSee('test-key')->assertDontSee('arr-secret');
    }

    public function test_request_connection_can_reuse_a_global_arr_integration_without_submitting_credentials(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $server = $this->server('Other');
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'radarr_url' => 'http://radarr.test', 'radarr_api_key' => 'global-secret']);
        Http::preventStrayRequests()->fake([
            'radarr.test/api/v3/system/status' => Http::response(['appName' => 'Radarr', 'version' => '5']),
            'radarr.test/api/v3/qualityprofile' => Http::response([['id' => 8, 'name' => 'HD']]),
            'radarr.test/api/v3/rootfolder' => Http::response([['path' => '/movies']]),
        ]);
        $path = '/admin/request-settings/'.$server->id;
        $data = ['type' => 'movie', 'enabled' => true, 'use_integration' => true, 'profile' => 8, 'root' => '/movies'];
        $this->actingAs($admin)->get('/admin/request-settings', $this->inertia())->assertOk()
            ->assertJsonPath('props.servers.0.connections.movie.integrationUrl', 'http://radarr.test')
            ->assertDontSee('global-secret');
        $this->postJson($path.'/options', $data)->assertOk()->assertJsonPath('profiles.0.id', 8);
        $this->post($path, $data)->assertRedirect('/admin/request-settings');
        $this->assertSame(['integration' => 'radarr', 'profile' => 8, 'root' => '/movies'], $server->fresh()->request_settings['movie']);
        Http::assertSent(fn (ClientRequest $request) => $request->hasHeader('X-Api-Key', 'global-secret'));
        app(SiteSettings::class)->set(['radarr_api_key' => 'rotated-secret']);
        $this->assertSame('rotated-secret', IntegrationEngine::arrConnection($server->fresh(), 'movie')['key']);
        ArrRequests::forServer($server->fresh(), 'movie')->options();
        Http::assertSent(fn (ClientRequest $request) => $request->hasHeader('X-Api-Key', 'rotated-secret'));
        $this->post('/admin/connections/radarr', ['url' => '', 'test' => false])->assertSessionHasErrors('url');
        app(SiteSettings::class)->set(['radarr_url' => '', 'radarr_api_key' => '']);
        $this->postJson($path.'/options', $data)->assertUnprocessable();
        $this->assertNull(ArrRequests::forServer($server->fresh(), 'movie'));
        $this->assertSame('radarr', $server->fresh()->request_settings['movie']['integration']);
        $this->assertSame('arr-secret', $server->fresh()->request_settings['tv']['key']);
    }
}
