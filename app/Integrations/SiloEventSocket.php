<?php

namespace App\Integrations;

use App\MediaServers\ServerHttp;
use RuntimeException;

/** Bounded, read-only WebSocket client for Silo's declared sessions channel. */
final class SiloEventSocket
{
    private const MAX_MESSAGE = 65536;

    private const PROTOCOL = 'silo.events.v2';

    /** @param callable(string): bool $message */
    public function listen(string $base, string $ticket, callable $message): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $ticket) !== 1) {
            throw new RuntimeException('Invalid Silo event ticket.');
        }
        $parts = parse_url(ServerHttp::checkedBase($base));
        if (! is_array($parts)) {
            throw new RuntimeException('Invalid Silo event endpoint.');
        }
        $host = (string) ($parts['host'] ?? '');
        $peer = trim($host, '[]');
        if (preg_match('/^[A-Za-z0-9._-]+$/D', $peer) !== 1 && filter_var($peer, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            throw new RuntimeException('Invalid Silo event host.');
        }
        $secure = strtolower((string) ($parts['scheme'] ?? '')) === 'https';
        $port = (int) ($parts['port'] ?? ($secure ? 443 : 80));
        $path = rtrim((string) ($parts['path'] ?? ''), '/').'/api/v2/events/ws?channels=sessions';
        if (preg_match('/[\x00-\x20\x7f]/', $path) === 1 || $port < 1 || $port > 65535) {
            throw new RuntimeException('Invalid Silo event path.');
        }
        $address = str_contains($peer, ':') ? '['.$peer.']' : $peer;
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $peer, 'SNI_enabled' => true]]);
        $socket = @stream_socket_client(($secure ? 'tls://' : 'tcp://').$address.':'.$port, $errorCode, $error, 5, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new RuntimeException('Silo event connection unavailable.');
        }
        try {
            $key = base64_encode(random_bytes(16));
            $headers = "GET ".$path." HTTP/1.1\r\nHost: ".$address.':'.$port."\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Version: 13\r\nSec-WebSocket-Key: ".$key."\r\nSec-WebSocket-Protocol: ".self::PROTOCOL.", silo.ticket.".$ticket."\r\n\r\n";
            $deadline = microtime(true) + 5;
            self::write($socket, $headers, $deadline);
            $response = '';
            while (! str_ends_with($response, "\r\n\r\n")) {
                $response .= self::read($socket, 1, $deadline) ?? throw new RuntimeException('Incomplete Silo event upgrade.');
                if (strlen($response) > 16384) {
                    throw new RuntimeException('Silo event upgrade too large.');
                }
            }
            self::validateUpgrade($response, $key);
            self::receive($socket, microtime(true) + 20, $message);
        } finally {
            fclose($socket);
        }
    }

    public static function validateUpgrade(string $response, string $key): void
    {
        $lines = explode("\r\n", $response);
        if (preg_match('/^HTTP\/1\.1 101(?: |$)/D', (string) array_shift($lines)) !== 1) {
            throw new RuntimeException('Silo refused event upgrade.');
        }
        $headers = [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $pair = explode(':', $line, 2);
            if (count($pair) !== 2) {
                throw new RuntimeException('Invalid Silo event upgrade.');
            }
            $name = strtolower(trim($pair[0]));
            if (isset($headers[$name])) {
                throw new RuntimeException('Duplicate Silo event upgrade header.');
            }
            $headers[$name] = trim($pair[1]);
        }
        $connection = array_map('trim', explode(',', strtolower($headers['connection'] ?? '')));
        if (strtolower($headers['upgrade'] ?? '') !== 'websocket' || ! in_array('upgrade', $connection, true)
            || ($headers['sec-websocket-protocol'] ?? null) !== self::PROTOCOL
            || isset($headers['sec-websocket-extensions'])
            || ! hash_equals(base64_encode(sha1($key.'258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true)), $headers['sec-websocket-accept'] ?? '')) {
            throw new RuntimeException('Invalid Silo event upgrade.');
        }
    }

    /**
     * @param  resource  $socket
     * @param  callable(string): bool  $message
     */
    public static function receive($socket, float $deadline, callable $message): void
    {
        $fragment = null;
        while (microtime(true) < $deadline) {
            $header = self::read($socket, 2, $deadline, true);
            if ($header === null) {
                return;
            }
            $first = ord($header[0]);
            $second = ord($header[1]);
            $opcode = $first & 15;
            $fin = ($first & 128) !== 0;
            if (($first & 112) !== 0 || ($second & 128) !== 0 || ! in_array($opcode, [0, 1, 8, 9, 10], true)) {
                throw new RuntimeException('Invalid Silo event frame.');
            }
            $length = $second & 127;
            if ($length === 126) {
                $extended = self::read($socket, 2, $deadline) ?? throw new RuntimeException('Incomplete Silo event frame.');
                $length = ord($extended[0]) * 256 + ord($extended[1]);
                if ($length < 126) {
                    throw new RuntimeException('Invalid Silo event frame length.');
                }
            } elseif ($length === 127) {
                $extended = self::read($socket, 8, $deadline) ?? throw new RuntimeException('Incomplete Silo event frame.');
                if (substr($extended, 0, 4) !== "\0\0\0\0" || substr($extended, 4, 4) !== "\0\x01\0\0") {
                    throw new RuntimeException('Silo event frame too large.');
                }
                $length = self::MAX_MESSAGE;
            }
            if ($length > self::MAX_MESSAGE || ($opcode >= 8 && (! $fin || $length > 125))) {
                throw new RuntimeException('Invalid Silo event frame size.');
            }
            $payload = $length === 0 ? '' : (self::read($socket, $length, $deadline) ?? throw new RuntimeException('Incomplete Silo event frame.'));
            if ($opcode === 8) {
                return;
            }
            if ($opcode === 9) {
                $mask = random_bytes(4);
                $masked = $payload ^ substr(str_repeat($mask, 32), 0, $length);
                self::write($socket, chr(138).chr(128 | $length).$mask.$masked, $deadline);

                continue;
            }
            if ($opcode === 10) {
                continue;
            }
            if ($opcode === 1) {
                if ($fragment !== null) {
                    throw new RuntimeException('Unexpected Silo event text frame.');
                }
                $fragment = $payload;
            } elseif ($fragment === null) {
                throw new RuntimeException('Unexpected Silo event continuation.');
            } else {
                $fragment .= $payload;
            }
            if (strlen($fragment) > self::MAX_MESSAGE) {
                throw new RuntimeException('Silo event message too large.');
            }
            if ($fin) {
                if (! $message($fragment)) {
                    return;
                }
                $fragment = null;
            }
        }
    }

    /** @param resource $socket */
    private static function read($socket, int $length, float $deadline, bool $idle = false): ?string
    {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                if ($idle && $buffer === '') {
                    return null;
                }
                throw new RuntimeException('Silo event read timed out.');
            }
            self::timeout($socket, $remaining);
            $chunk = fread($socket, $length - strlen($buffer));
            if ($chunk === false || ($chunk === '' && feof($socket))) {
                throw new RuntimeException('Silo event connection closed.');
            }
            if ($chunk === '') {
                if ($idle && $buffer === '') {
                    return null;
                }
                throw new RuntimeException('Incomplete Silo event frame.');
            }
            $buffer .= $chunk;
        }

        return $buffer;
    }

    /** @param resource $socket */
    private static function write($socket, string $payload, float $deadline): void
    {
        while ($payload !== '') {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new RuntimeException('Silo event write timed out.');
            }
            self::timeout($socket, $remaining);
            $written = fwrite($socket, $payload);
            if ($written === false || $written === 0) {
                throw new RuntimeException('Silo event write failed.');
            }
            $payload = substr($payload, $written);
        }
    }

    /** @param resource $socket */
    private static function timeout($socket, float $remaining): void
    {
        $seconds = (int) $remaining;
        stream_set_timeout($socket, $seconds, max(1, (int) (($remaining - $seconds) * 1000000)));
    }
}
