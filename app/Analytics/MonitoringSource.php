<?php

namespace App\Analytics;

use App\Integrations\Tracearr;
use App\MediaServers\Data\SessionData;
use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use App\Services\Watching;
use Throwable;

/**
 * One Tracearr snapshot per collection tick. Explicit server UUID + provider
 * is required; names and display aliases cannot establish account identity.
 */
final class MonitoringSource
{
    public const MODES = ['auto', 'native', 'tracearr'];

    private ?array $snapshot = null;

    private bool $attempted = false;

    /** @return list<SessionData> */
    public function tracearr(MediaServer $server): array
    {
        if ($server->tracearr_server_id === null) {
            throw new MediaServerException('Tracearr monitoring requires a server mapping.');
        }
        if (! $this->attempted) {
            $this->attempted = true;
            try {
                $client = Tracearr::fromSettings();
                $this->snapshot = $client?->monitoringSnapshot();
            } catch (Throwable) {
                $this->snapshot = null;
            }
        }
        if ($this->snapshot === null) {
            throw new MediaServerException('Tracearr monitoring is unavailable.');
        }
        $matches = array_values(array_filter($this->snapshot['servers'], fn (array $row) => $row['server_id'] === $server->tracearr_server_id));
        if (count($matches) !== 1 || ($matches[0]['server_type'] ?? null) !== $server->type->value
            || ($matches[0]['status'] ?? null) !== 'up' || ($matches[0]['historical'] ?? null) !== false) {
            throw new MediaServerException('The mapped Tracearr server is not reporting live activity.');
        }
        $sessions = [];
        foreach ($this->snapshot['streams'] as $row) {
            if ($row['server_id'] !== $server->tracearr_server_id) {
                continue;
            }
            if (($row['server_type'] ?? null) !== $server->type->value) {
                throw new MediaServerException('Tracearr returned a mismatched server type.');
            }
            $session = $this->session($row);
            if (isset($sessions[$session->key])) {
                throw new MediaServerException('Tracearr returned duplicate streams.');
            }
            $sessions[$session->key] = $session;
        }

        return array_values($sessions);
    }

    /** @param  array<string, mixed>  $row */
    private function session(array $row): SessionData
    {
        $type = self::text($row['media_type'] ?? null);
        $media = self::text($row['media_title'] ?? null) ?? '?';
        $show = $type === 'episode' ? self::text($row['show_title'] ?? null) : null;
        $mode = match (Watching::playbackMode($row)) {
            'direct-play', 'direct_play' => SessionData::DIRECT_PLAY,
            'direct-stream', 'direct_stream' => SessionData::DIRECT_STREAM,
            'transcode' => SessionData::TRANSCODE,
            default => null,
        };

        return new SessionData(
            key: 'tracearr:'.hash('sha256', $row['id']),
            userId: null,
            username: self::text($row['username'] ?? null),
            title: $show ?? $media,
            show: $show,
            episode: $show === null ? null : $media,
            type: $type,
            positionMs: self::number($row['progress_ms'] ?? null),
            durationMs: self::number($row['duration_ms'] ?? null),
            state: in_array($row['state'] ?? null, ['playing', 'paused', 'buffering'], true) ? $row['state'] : null,
            client: self::text($row['player'] ?? null),
            device: self::text($row['device'] ?? null),
            platform: self::text($row['platform'] ?? null),
            videoCodec: self::text($row['stream_video_codec'] ?? null),
            audioCodec: self::text($row['stream_audio_codec'] ?? null),
            height: $mode === SessionData::DIRECT_PLAY || $mode === SessionData::DIRECT_STREAM ? self::number($row['source_video_height'] ?? null) : null,
            bitrateKbps: self::number($row['bitrate'] ?? null),
            decision: $mode,
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        return is_numeric($value) && (float) $value >= 0 && (float) $value <= 2147483647 ? (int) round((float) $value) : null;
    }
}
