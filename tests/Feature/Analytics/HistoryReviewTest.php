<?php

namespace Tests\Feature\Analytics;

use App\Analytics\HistoryReview;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistoryReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_overlap_review_only_pairs_same_member_server_and_title_and_preserves_history(): void
    {
        $server = MediaServer::create(['name' => 'Home', 'type' => 'silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $row = ['media_server_id' => $server->id, 'user_id' => $member->id, 'title' => 'Film', 'media_type' => 'movie',
            'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(20), 'last_seen_at' => now()->subMinutes(20)];
        $native = PlaySession::create(['source' => 'live', 'session_key' => 'native'] + $row);
        $trace = PlaySession::create(['source' => 'tracearr', 'session_key' => 'trace'] + $row);
        PlaySession::create(['source' => 'tracearr', 'session_key' => 'other', 'user_id' => $other->id] + $row);
        PlaySession::create(['source' => 'tracearr', 'session_key' => 'different', 'title' => 'Different'] + $row);
        PlaySession::create(['source' => 'tracearr', 'session_key' => 'unknown', 'user_id' => null] + $row);
        $review = app(HistoryReview::class)->review($server->id);
        $this->assertCount(1, $review['pairs']);
        $this->assertSame($native->id, $review['pairs'][0]['native_id']);
        $this->assertSame($trace->id, $review['pairs'][0]['tracearr_id']);
        $this->assertFalse($review['truncated']);
        $this->assertSame(5, PlaySession::count());
    }
}
