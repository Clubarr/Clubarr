<?php

namespace Tests\Feature\Runtime;

use App\Models\User;
use App\Services\PosterCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Cached posters expire, failures are forgotten soon, and all posters stay under a size limit. */
class PosterCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
    }

    private function rows(): array
    {
        return DB::table('cache')->pluck('key')->map(fn ($key) => substr($key, strlen((string) config('cache.prefix'))))->sort()->values()->all();
    }

    public function test_a_failed_fetch_is_remembered_for_an_hour_and_a_poster_for_its_ttl(): void
    {
        $calls = 0;
        $fetch = function () use (&$calls) {
            $calls++;

            return null;
        };
        $this->assertNull(PosterCache::remember('clubarr:poster:missing', 86400, $fetch));
        $this->assertNull(PosterCache::remember('clubarr:poster:missing', 86400, $fetch));
        $this->assertSame(1, $calls);
        $this->travel(PosterCache::MISS_TTL + 1)->seconds();
        PosterCache::remember('clubarr:poster:missing', 86400, $fetch);
        $this->assertSame(2, $calls);

        $image = PosterCache::remember('clubarr:poster:found', 86400, fn () => ['type' => 'image/png', 'body' => "\x89PNG-bytes"]);
        $this->assertSame(['type' => 'image/png', 'body' => "\x89PNG-bytes"], $image);
        $this->assertSame($image, PosterCache::remember('clubarr:poster:found', 86400, fn () => null));
    }

    public function test_pruning_removes_expired_entries_and_the_oldest_posters_over_the_limit(): void
    {
        config(['clubarr.poster_cache_mb' => 1]);
        Cache::put('clubarr:something-else', 'kept', 3600);
        Cache::put('clubarr:expired-thing', 'old', 60);
        $this->travel(2)->minutes();
        $body = str_repeat('x', 400 * 1024); // about 530 KB each once encoded: two fit under 1 MB, three don't
        foreach (['a' => 1, 'b' => 2, 'c' => 3] as $name => $hours) {
            PosterCache::remember('clubarr:server-poster:'.$name, $hours * 3600, fn () => ['type' => 'image/jpeg', 'body' => $body]);
        }

        $this->artisan('clubarr:prune-cache')->assertSuccessful();

        $this->assertSame(['clubarr:server-poster:c', 'clubarr:something-else'], $this->rows());
    }

    public function test_a_catalog_poster_that_is_not_there_is_not_kept_for_a_week(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save(); // set up, so pages are not sent to /setup
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        Http::fake(['image.tmdb.org/*' => Http::sequence()->push('', 404)->push("\xFF\xD8jpeg", 200, ['Content-Type' => 'image/jpeg'])]);

        $this->actingAs($member)->get('/tmdb/abcdefghij.jpg')->assertNotFound();
        $this->travel(PosterCache::MISS_TTL + 1)->seconds();
        $this->actingAs($member)->get('/tmdb/abcdefghij.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }
}
