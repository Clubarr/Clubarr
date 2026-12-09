<?php

namespace App\Analytics;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** Tracearr v2 SSE has no replay. Events are only hints to re-read REST. */
final class TracearrEventHints
{
    public const DIRTY = 'clubarr:activity:tracearr:dirty';

    public const LAST_SIGNAL = 'clubarr:activity:tracearr:last-signal';

    public const STATUS = 'clubarr:activity:tracearr:status';

    public const RETRY = 'clubarr:activity:tracearr:retry';

    private const MAX_FRAME = 65536;

    private string $buffer = '';

    private bool $ready = false;

    /** @param list<string> $serverIds */
    public function __construct(private array $serverIds) {}

    public function ready(): bool
    {
        return $this->ready;
    }

    public function feed(string $chunk): void
    {
        $this->buffer .= $chunk;
        while (preg_match('/\r?\n\r?\n/', $this->buffer, $match, PREG_OFFSET_CAPTURE) === 1) {
            $offset = $match[0][1];
            if ($offset > self::MAX_FRAME) {
                throw new RuntimeException('Tracearr event frame too large.');
            }
            $frame = substr($this->buffer, 0, $offset);
            $this->buffer = substr($this->buffer, $offset + strlen($match[0][0]));
            $this->accept($frame);
        }
        if (strlen($this->buffer) > self::MAX_FRAME) {
            throw new RuntimeException('Tracearr event frame too large.');
        }
    }

    private function accept(string $frame): void
    {
        $event = '';
        $data = [];
        foreach (explode("\n", str_replace("\r\n", "\n", $frame)) as $line) {
            if (str_starts_with($line, 'event:')) {
                $event = trim(substr($line, 6));
            } elseif (str_starts_with($line, 'data:')) {
                $data[] = ltrim(substr($line, 5), ' ');
            }
        }
        $payload = json_decode(implode("\n", $data), true, 16);
        if (! is_array($payload) || ($payload['type'] ?? null) !== $event || ! is_array($payload['data'] ?? null)) {
            return;
        }
        if ($event === 'ready') {
            $this->ready = true;
        } elseif (! in_array($event, ['stream.started', 'stream.updated', 'stream.stopped', 'server.health'], true)) {
            return;
        } else {
            $server = $payload['data']['server_id'] ?? null;
            if (! $this->ready || (! in_array($server, $this->serverIds, true) && ! ($event === 'stream.stopped' && $server === null))) {
                return;
            }
        }
        // Coalesce bursts: one dirty hint, never a queue of provider payloads.
        if (Cache::add(self::DIRTY, true, 120)) {
            Cache::put(self::LAST_SIGNAL, now()->getTimestamp(), 86400);
        }
    }
}
