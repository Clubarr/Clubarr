<?php

namespace Tests\Feature\MediaServers;

use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Passing failures: reads are tried again with growing waits, writes never. */
class ServerHttpTest extends TestCase
{
    private function client(): ServerHttp
    {
        return new ServerHttp('http://jf.local', ['X-Emby-Token' => 'secret-key'], 'Jellyfin');
    }

    public function test_a_read_is_tried_again_after_a_busy_answer_and_a_dropped_connection(): void
    {
        Sleep::fake();
        Http::fake(['jf.local/*' => Http::sequence()->push('', 503)->pushFailedConnection('cURL error 7: Failed to connect')->push(['Version' => '10.9'], 200)]);

        $this->assertSame(['Version' => '10.9'], $this->client()->json('GET', '/System/Info'));
        Http::assertSentCount(3);
        Sleep::assertSequence([Sleep::for(250)->milliseconds(), Sleep::for(1000)->milliseconds()]);
    }

    public function test_a_read_gives_up_after_three_tries_with_a_safe_error(): void
    {
        Sleep::fake();
        Http::fake(['jf.local/*' => Http::response('Bad gateway secret-key-in-body-xxxxxxxxxxxxxxxx', 502)]);

        try {
            $this->client()->json('GET', '/Users');
            $this->fail('No exception');
        } catch (MediaServerException $e) {
            $this->assertSame(502, $e->getCode());
            $this->assertStringNotContainsString('secret-key-in-body', $e->getMessage());
        }
        Http::assertSentCount(3);
    }

    public function test_a_write_is_never_repeated(): void
    {
        Sleep::fake();
        Http::fake(['jf.local/*' => Http::response('', 503)]);

        $this->expectException(MediaServerException::class);
        try {
            $this->client()->json('POST', '/Users/New', json: ['Name' => 'anna']);
        } finally {
            Http::assertSentCount(1);
            Sleep::assertNeverSlept();
        }
    }

    public function test_a_timeout_and_a_refused_key_are_not_repeated(): void
    {
        Sleep::fake();
        Http::fake(['jf.local/slow' => Http::failedConnection('cURL error 28: Operation timed out'), 'jf.local/*' => Http::response('', 401)]);

        foreach (['/slow', '/Users'] as $path) {
            try {
                $this->client()->json('GET', $path);
                $this->fail('No exception');
            } catch (MediaServerException) {
            }
        }
        Http::assertSentCount(2);
        Sleep::assertNeverSlept();
    }
}
