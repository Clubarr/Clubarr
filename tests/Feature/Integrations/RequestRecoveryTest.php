<?php

namespace Tests\Feature\Integrations;

use App\MediaServers\MediaServerException;
use App\Models\MediaRequest;
use App\Models\User;
use App\Services\DirectRequests;
use App\Services\Requests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_seerr_replay_must_match_saved_title_and_provider(): void
    {
        $member = User::factory()->create();
        $key = str_repeat('b', 32);
        $member->mediaRequests()->create(['title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'submission_key' => $key]);
        Http::fake();
        $requests = app(Requests::class);
        $requests->request($member, 'movie', 42, $key);
        $this->expectException(MediaServerException::class);
        try {
            $requests->request($member, 'tv', 42, $key);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_scheduler_ignores_external_and_invalid_direct_records(): void
    {
        $member = User::factory()->create();
        $common = ['title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'status' => 'processing', 'next_check_at' => now()->subMinute()];
        $external = $member->mediaRequests()->create($common);
        $invalid = $member->mediaRequests()->create($common + ['arr_title_id' => 0]);
        Http::fake();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->assertSame('processing', $external->fresh()->status);
        $this->assertSame('processing', $invalid->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_closed_request_cannot_be_reprocessed_by_direct_checker(): void
    {
        $member = User::factory()->create();
        $entry = $member->mediaRequests()->create(['title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42, 'status' => 'declined', 'cost' => 1]);
        Http::fake();
        app(DirectRequests::class)->check($entry);
        $this->assertSame('declined', MediaRequest::findOrFail($entry->id)->status);
        Http::assertNothingSent();
    }

    public function test_scheduler_skips_busy_request_and_recovers_after_lock_release(): void
    {
        $member = User::factory()->create();
        $entry = $member->mediaRequests()->create([
            'title' => 'Film', 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42,
            'status' => 'queued', 'cost' => 1, 'next_check_at' => now()->subMinute(),
            'expires_at' => now()->addDay(),
        ]);
        Http::fake();
        $lock = Cache::lock('clubarr:media-request:'.$entry->id, 180);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('clubarr:check-requests')->assertSuccessful();
            $this->assertSame('queued', $entry->fresh()->status);
            $this->assertSame(0, $entry->fresh()->refunded_units);
        } finally {
            $lock->release();
        }
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->assertSame('cancelled', $entry->fresh()->status);
        $this->assertSame(1, $entry->fresh()->refunded_units);
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->assertSame(1, $entry->fresh()->refunded_units);
        $this->assertDatabaseCount('media_requests', 1);
        Http::assertNothingSent();
    }
}
