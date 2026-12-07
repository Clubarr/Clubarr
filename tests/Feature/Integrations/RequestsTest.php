<?php

namespace Tests\Feature\Integrations;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Http\Middleware\HandleInertiaRequests;
use App\MediaServers\MediaServerException;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\RequestArtwork;
use App\Services\Requests;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.local', 'seerr_api_key' => 'sk']);
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->anna->forceFill(['request_limit' => 2, 'seerr_access' => true])->save();
        ServerAccount::create(['user_id' => $this->anna->id, 'media_server_id' => $server->id, 'remote_id' => 'jf-anna', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        Http::fake([
            'seerr.local/api/v1/settings/main' => Http::response(['mediaServerType' => 2]),
            'seerr.local/api/v1/user?*' => Http::response(['results' => [['id' => 7, 'jellyfinUserId' => 'jf-anna']]]),
            'seerr.local/api/v1/movie/*' => function (Request $request) {
                $id = (int) basename($request->url());

                return Http::response([
                    'id' => $id, 'title' => 'The Matrix', 'releaseDate' => '1999-03-31', 'posterPath' => '/m.jpg',
                    'mediaInfo' => ['status' => match ($id) {
                        605 => 3,
                        606 => 5,
                        default => 1,
                    }],
                ]);
            },
            'seerr.local/api/v1/request' => Http::response(['id' => 1], 201),
            'seerr.local/api/v1/search?*' => Http::response(['results' => [['id' => 603, 'mediaType' => 'movie', 'title' => 'The Matrix']]]),
            'seerr.local/api/v1/request?*' => Http::response(['results' => [['media' => ['tmdbId' => 603, 'mediaType' => 'movie', 'status' => 5]]]]),
        ]);
    }

    public function test_a_request_is_made_as_the_members_own_seerr_user_within_the_weekly_limit(): void
    {
        $requests = new Requests;
        $requests->request($this->anna, 'movie', 603);
        $requests->request($this->anna, 'movie', 604);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/v1/request')
            && $r->header('X-API-User')[0] === '7' && $r['mediaId'] === 603 && $r->header('X-Api-Key')[0] === 'sk');
        $this->assertSame(7, $this->anna->fresh()->seerr_user_id);
        $this->assertSame(0, $requests->remaining($this->anna));

        $this->expectException(MediaServerException::class);
        $requests->request($this->anna, 'movie', 603);
    }

    public function test_a_stale_search_cannot_submit_a_title_now_available_or_in_progress_in_seerr(): void
    {
        User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->anna);
        $this->post('/requests', ['type' => 'movie', 'tmdb' => 605])
            ->assertSessionHasErrors(['request' => 'This title has already been requested.']);
        $this->post('/requests', ['type' => 'movie', 'tmdb' => 606])
            ->assertSessionHasErrors(['request' => 'This title is already available.']);
        $this->assertDatabaseCount('media_requests', 0);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v1/request'));
    }

    public function test_old_requests_and_no_limit(): void
    {
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 1, 'title' => 'Old'])->forceFill(['created_at' => now()->subDays(8)])->save();
        $this->assertSame(2, (new Requests)->remaining($this->anna), 'older than a week does not count');

        $this->anna->forceFill(['request_limit' => null])->save();
        $this->assertNull((new Requests)->remaining($this->anna));
    }

    public function test_no_access_no_requests_and_bad_input_is_refused(): void
    {
        $requests = new Requests;
        foreach ([['show', 1], ['movie', 0]] as [$type, $id]) {
            try {
                $requests->request($this->anna, $type, $id);
                $this->fail('accepted '.$type);
            } catch (MediaServerException) {
                $this->assertTrue(true);
            }
        }
        $this->anna->forceFill(['access_expires_at' => now()->subDay()])->save();
        $this->expectException(MediaServerException::class);
        $requests->request($this->anna, 'movie', 603);
    }

    public function test_requests_are_only_for_members_the_admin_gave_them_to(): void
    {
        $this->anna->forceFill(['seerr_access' => false])->save();
        $this->actingAs($this->anna);
        $this->assertFalse(app(Requests::class)->availableFor($this->anna));
        $this->expectException(MediaServerException::class);
        app(Requests::class)->seerrUser($this->anna);
    }

    public function test_the_member_workspace_can_search_and_submit_a_request(): void
    {
        User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->anna);
        $version = app(HandleInertiaRequests::class)->version(HttpRequest::create('/requests'));
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $version ?? ''];

        $this->get('/requests', $headers)->assertOk()
            ->assertJsonPath('component', 'MemberRequests')
            ->assertJsonPath('props.remaining', 2);
        $this->get('/requests?search=Matrix', $headers + [
            'X-Inertia-Partial-Component' => 'MemberRequests', 'X-Inertia-Partial-Data' => 'catalog',
        ])->assertOk()->assertJsonPath('props.catalog.results.0.title', 'The Matrix')
            ->assertJsonPath('props.catalog.results.0.idKind', 'tmdb');

        $this->post('/requests', ['type' => 'movie', 'tmdb' => 603, 'search' => 'Matrix'])
            ->assertRedirect('/requests?search=Matrix')
            ->assertSessionHas('inertia.flash_data.requestCreated');
        $this->assertDatabaseHas('media_requests', ['user_id' => $this->anna->id, 'tmdb_id' => 603]);

        $this->get('/requests', $headers + [
            'X-Inertia-Partial-Component' => 'MemberRequests', 'X-Inertia-Partial-Data' => 'history,remaining',
        ])->assertOk()->assertJsonPath('props.remaining', 1)->assertJsonPath('props.history.0.status', 'available');

        $this->anna->forceFill(['seerr_access' => false])->save();
        $this->studio('/requests', 'MemberRequests')->assertJsonPath('props.requestAccess.state', 'not_allowed')->assertJsonPath('props.catalogEnabled', false);
        $this->post('/requests', ['type' => 'movie', 'tmdb' => 603])->assertForbidden();
    }

    public function test_when_seerr_does_not_answer_the_members_saved_requests_still_show_with_an_unknown_status(): void
    {
        // Was: an empty "My requests" ("your requests will appear here") although the member had made requests.
        $this->anna->forceFill(['seerr_user_id' => 7])->save();
        MediaRequest::create(['user_id' => $this->anna->id, 'type' => 'movie', 'tmdb_id' => 603, 'title' => 'The Matrix']);
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        MediaRequest::create(['user_id' => $bob->id, 'type' => 'movie', 'tmdb_id' => 604, 'title' => 'Not Annas']);
        app(RequestArtwork::class)->primeSeerr(['type' => 'movie', 'tmdb' => 603, 'title' => 'The Matrix', 'year' => 1999, 'poster' => '/matrix.jpg']);
        Http::swap(new Factory);
        Http::fake(['seerr.local/*' => Http::response('down', 500)]);

        $history = app(Requests::class)->recent($this->anna);

        $this->assertCount(1, $history);
        $this->assertSame('tmdb', $history[0]['idKind']);
        $this->assertSame(route('filament.app.tmdb', 'matrix.jpg'), $history[0]['poster']);
        $this->assertSame(1999, $history[0]['year']);
        $this->assertSame(['movie', 603, 'The Matrix', 'unknown', true], [$history[0]['type'], $history[0]['tmdb'], $history[0]['title'], $history[0]['status'], $history[0]['stale']]);
    }
}
