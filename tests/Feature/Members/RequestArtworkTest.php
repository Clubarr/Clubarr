<?php

namespace Tests\Feature\Members;

use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Services\RequestArtwork;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestArtworkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.test', 'seerr_api_key' => 'secret']);
        Http::preventStrayRequests();
    }

    private function movie(int $id = 42): array
    {
        return ['id' => $id, 'title' => 'Example', 'releaseDate' => '2020-01-01', 'posterPath' => '/example.jpg'];
    }

    public function test_identical_overlapping_lookups_do_not_call_the_provider_twice(): void
    {
        $artwork = app(RequestArtwork::class);
        $calls = 0;
        $overlap = null;
        Http::fake(['seerr.test/api/v1/movie/42' => function () use ($artwork, &$calls, &$overlap) {
            if (++$calls === 1) {
                $overlap = $artwork->get('movie', 42);
            }

            return Http::response($this->movie());
        }]);

        $first = $artwork->get('movie', 42);
        $this->assertSame(1, $calls);
        $this->assertNull($overlap['poster']);
        $this->assertSame(route('filament.app.tmdb', 'example.jpg'), $first['poster']);
        $this->assertSame($first, $artwork->get('movie', 42));
        Http::assertSentCount(1);
    }

    public function test_refresh_failure_retains_good_artwork_and_skips_other_cold_titles_during_cooldown(): void
    {
        $down = false;
        Http::fake(['seerr.test/api/v1/movie/*' => function () use (&$down) {
            return $down ? Http::response('down', 500) : Http::response($this->movie());
        }]);
        $artwork = app(RequestArtwork::class);
        $good = $artwork->get('movie', 42);
        $this->assertNotNull($good['poster']);
        $this->travel(25)->hours();
        $down = true;

        $this->assertSame($good, $artwork->get('movie', 42));
        $this->assertSame($good, $artwork->get('movie', 42));
        $this->assertNull($artwork->get('movie', 43)['poster']);
        Http::assertSentCount(2);

        $this->travel(61)->seconds();
        $down = false;
        $this->assertSame($good, $artwork->get('movie', 42));
        Http::assertSentCount(3);
    }

    public function test_stale_artwork_is_not_retained_indefinitely(): void
    {
        $down = false;
        Http::fake(['seerr.test/api/v1/movie/42' => function () use (&$down) {
            return $down ? Http::response('down', 500) : Http::response($this->movie());
        }]);
        $artwork = app(RequestArtwork::class);
        $this->assertNotNull($artwork->get('movie', 42)['poster']);
        $this->travel(8)->days();
        $down = true;

        $this->assertNull($artwork->get('movie', 42)['poster']);
        $this->assertNull($artwork->cached('movie', 42)['poster']);
        Http::assertSentCount(2);
    }

    public function test_missing_titles_are_cached_briefly_without_opening_the_outage_cooldown(): void
    {
        $missing = true;
        Http::fake([
            'seerr.test/api/v1/movie/42' => function () use (&$missing) {
                return $missing ? Http::response([], 404) : Http::response($this->movie());
            },
            'seerr.test/api/v1/movie/43' => Http::response($this->movie(43)),
        ]);
        $artwork = app(RequestArtwork::class);
        $this->assertNull($artwork->get('movie', 42)['poster']);
        $this->assertNull($artwork->get('movie', 42)['poster']);
        $this->assertNotNull($artwork->get('movie', 43)['poster']);
        Http::assertSentCount(2);
        $this->travel(301)->seconds();
        $missing = false;
        $this->assertNotNull($artwork->get('movie', 42)['poster']);
        Http::assertSentCount(3);
    }

    public function test_existing_catalogue_metadata_can_prime_artwork_without_an_extra_lookup(): void
    {
        $artwork = app(RequestArtwork::class);
        $artwork->primeSeerr(['type' => 'movie', 'tmdb' => 42, 'title' => 'Example', 'year' => 2020, 'poster' => '/example.jpg']);
        $this->assertSame(route('filament.app.tmdb', 'example.jpg'), $artwork->get('movie', 42)['poster']);

        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'http://jf.test', 'api_key' => 'key', 'is_enabled' => true, 'request_settings' => [
            'tv' => ['url' => 'http://sonarr.test', 'key' => 'arr-key', 'profile' => 1, 'root' => '/tv'],
        ]]);
        $this->assertTrue($server->is_enabled);
        $artwork->primeArr($server, 'tv', ['tvdbId' => 42, 'title' => 'Series', 'year' => 2021, 'images' => [['coverType' => 'poster', 'remoteUrl' => 'https://artworks.thetvdb.com/banners/series/42/posters/example.jpg']]]);
        $this->assertSame(route('filament.app.tvdb', 'series/42/posters/example.jpg'), $artwork->get('tv', 42, $server, true)['poster']);
        Http::assertNothingSent();
    }

    public function test_configuration_changes_do_not_reuse_previous_source_artwork_or_cooldown(): void
    {
        Http::fake([
            'seerr.test/api/v1/movie/42' => Http::response('down', 500),
            'new.test/api/v1/movie/42' => Http::response($this->movie()),
            'other.test/api/v1/movie/42' => Http::response(array_replace($this->movie(), ['posterPath' => '/other.jpg'])),
        ]);
        $artwork = app(RequestArtwork::class);
        $this->assertNull($artwork->get('movie', 42)['poster']);
        app(SiteSettings::class)->set(['seerr_url' => 'http://new.test']);
        $this->assertSame(route('filament.app.tmdb', 'example.jpg'), $artwork->get('movie', 42)['poster']);
        app(SiteSettings::class)->set(['seerr_url' => 'http://other.test']);
        $this->assertSame(route('filament.app.tmdb', 'other.jpg'), $artwork->get('movie', 42)['poster']);
        Http::assertSentCount(3);
    }

    public function test_unsafe_primed_poster_does_not_override_real_artwork(): void
    {
        Http::fake(['seerr.test/api/v1/movie/42' => Http::response($this->movie())]);
        $artwork = app(RequestArtwork::class);
        $artwork->primeSeerr(['type' => 'movie', 'tmdb' => 42, 'title' => 'Example', 'year' => 2020, 'poster' => 'https://outside.test/example.jpg']);
        $this->assertSame(route('filament.app.tmdb', 'example.jpg'), $artwork->get('movie', 42)['poster']);
        Http::assertSentCount(1);
    }
}
