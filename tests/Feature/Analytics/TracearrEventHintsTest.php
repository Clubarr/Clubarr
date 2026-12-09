<?php

namespace Tests\Feature\Analytics;

use App\Analytics\ActivityCollector;
use App\Analytics\TracearrEventHints;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

class TracearrEventHintsTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER = '7ba31a8d-c4d0-41ce-b5ef-fb902926325c';

    public function test_fragmented_frames_only_schedule_authoritative_refresh_for_mapped_servers(): void
    {
        $hints = new TracearrEventHints([self::SERVER]);
        $hints->feed("event: ready\ndata: {\"type\":\"ready\",\"data\":{}}\n\n");
        $this->assertTrue($hints->ready());
        $this->assertTrue(Cache::get(TracearrEventHints::DIRTY));
        Cache::forget(TracearrEventHints::DIRTY);
        $frame = "event: stream.started\r\ndata: ".json_encode(['type' => 'stream.started', 'data' => ['server_id' => self::SERVER, 'media_title' => 'private-film']])."\r\n\r\n";
        $hints->feed(substr($frame, 0, 20));
        $this->assertNull(Cache::get(TracearrEventHints::DIRTY));
        $hints->feed(substr($frame, 20));
        $this->assertTrue(Cache::get(TracearrEventHints::DIRTY));
        $this->assertIsInt(Cache::get(TracearrEventHints::LAST_SIGNAL));
        $this->assertNull(Cache::get(ActivityCollector::LIVE));
        Cache::forget(TracearrEventHints::DIRTY);
        $hints->feed("event: stream.started\ndata: {\"type\":\"stream.started\",\"data\":{\"server_id\":\"foreign\"}}\n\n");
        $hints->feed("event: violation.created\ndata: {\"type\":\"violation.created\",\"data\":{\"server_id\":\"".self::SERVER."\"}}\n\n");
        $this->assertNull(Cache::get(TracearrEventHints::DIRTY));
    }

    public function test_unscoped_stop_after_ready_requires_resync_and_oversize_frames_are_rejected(): void
    {
        $hints = new TracearrEventHints([self::SERVER]);
        $hints->feed("event: stream.stopped\ndata: {\"type\":\"stream.stopped\",\"data\":{\"server_id\":null}}\n\n");
        $this->assertNull(Cache::get(TracearrEventHints::DIRTY));
        $hints->feed("event: ready\ndata: {\"type\":\"ready\",\"data\":{}}\n\n");
        Cache::forget(TracearrEventHints::DIRTY);
        $hints->feed("event: stream.stopped\ndata: {\"type\":\"stream.stopped\",\"data\":{\"server_id\":null}}\n\n");
        $this->assertTrue(Cache::get(TracearrEventHints::DIRTY));
        $this->expectException(RuntimeException::class);
        $hints->feed(str_repeat('x', 65537));
    }
}
