<?php

namespace Tests\Feature\Analytics;

use App\Analytics\SiloEventHints;
use App\Analytics\TracearrEventHints;
use App\Integrations\SiloEventSocket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

class SiloEventHintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_confirmed_sessions_subscription_can_request_refresh(): void
    {
        $hints = new SiloEventHints(42);
        $hints->message('{"type":"event","channel":"sessions","event":"session.started","data":{"session_id":"private"}}');
        $this->assertNull(Cache::get(TracearrEventHints::DIRTY));
        $hints->message('{"type":"hello","available_channels":["sessions","catalog"],"required_action":"none"}');
        $hints->message('{"type":"subscribed","channels":["sessions"]}');
        $this->assertTrue($hints->subscribed());
        $this->assertTrue(Cache::get(TracearrEventHints::DIRTY));
        Cache::forget(TracearrEventHints::DIRTY);
        $hints->message('{"type":"event","channel":"catalog","event":"catalog.item.changed","data":{}}');
        $this->assertNull(Cache::get(TracearrEventHints::DIRTY));
        $hints->message('{"type":"event","channel":"sessions","event":"session.paused","data":{"session_id":"private"}}');
        $this->assertTrue(Cache::get(TracearrEventHints::DIRTY));
        $this->assertIsInt(Cache::get(SiloEventHints::signalKey(42)));
        $this->expectException(RuntimeException::class);
        $hints->message('{"type":"access_changed"}');
    }

    public function test_upgrade_must_select_public_protocol_not_ticket_or_redirect(): void
    {
        $key = base64_encode(str_repeat('a', 16));
        $accept = base64_encode(sha1($key.'258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        $headers = "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: ".$accept."\r\nSec-WebSocket-Protocol: silo.events.v2\r\n\r\n";
        SiloEventSocket::validateUpgrade($headers, $key);
        $this->assertTrue(true);
        $this->expectException(RuntimeException::class);
        SiloEventSocket::validateUpgrade(str_replace('silo.events.v2', 'silo.ticket.secret', $headers), $key);
    }

    public function test_bounded_socket_reader_handles_fragmentation_and_ping(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($pair);
        [$client, $peer] = $pair;
        try {
            // Fragmented text with a ping interleaved, then a completed text message.
            fwrite($peer, "\x01\x05hello\x89\x01x\x80\x06 world");
            $messages = [];
            SiloEventSocket::receive($client, microtime(true) + 1, function (string $message) use (&$messages): bool {
                $messages[] = $message;

                return false;
            });
            $this->assertSame(['hello world'], $messages);
            stream_set_timeout($peer, 1);
            $pong = fread($peer, 7);
            $this->assertIsString($pong);
            $this->assertSame("\x8a\x81", substr($pong, 0, 2));
            $this->assertSame('x', $pong[6] ^ $pong[2]);
        } finally {
            fclose($client);
            fclose($peer);
        }
    }

    public function test_server_masked_frames_are_rejected(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($pair);
        [$client, $peer] = $pair;
        try {
            fwrite($peer, "\x81\x81");
            $this->expectException(RuntimeException::class);
            SiloEventSocket::receive($client, microtime(true) + 1, fn () => true);
        } finally {
            fclose($client);
            fclose($peer);
        }
    }
}
