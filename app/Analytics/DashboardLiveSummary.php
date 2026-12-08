<?php

namespace App\Analytics;

use App\Models\MediaServer;
use App\Models\User;

/** A cache-only projection: all current counts, at most eight detailed rows. */
final class DashboardLiveSummary
{
    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $live = ActivityCollector::live();
        $fresh = ActivityCollector::fresh($live);
        $servers = MediaServer::query()->orderBy('name')->get(['id', 'name', 'type', 'is_enabled'])->mapWithKeys(fn (MediaServer $server) => [
            $server->id => ['id' => $server->id, 'name' => $server->name, 'type' => $server->type->value]
                + ActivityCollector::observation($server, $live, $fresh),
        ]);
        $groups = [];
        $historical = 0;
        foreach ($live['sessions'] as $session) {
            $server = $servers->get($session['serverId']);
            if ($server === null || in_array($server['state'], ['disabled', 'unsupported'], true)) {
                continue;
            }
            if ($server['state'] !== 'ok' || ! empty($session['stale'])) {
                $historical++;

                continue;
            }
            $groups[$session['serverId']][] = $session;
        }

        $measured = 0;
        $streams = 0;
        $directPlay = $directStream = $transcode = $bandwidthKnown = $estimated = $kbps = $currentRecords = 0;
        $preview = [];
        foreach ($servers as $server) {
            if ($server['state'] !== 'ok') {
                continue;
            }
            $measured++;
            $streams += $server['streams'];
            $rows = $groups[$server['id']] ?? [];
            if (count($rows) > $server['streams']) {
                continue;
            }
            foreach ($rows as $row) {
                $currentRecords++;
                match ($row['decision'] ?? null) {
                    'direct_play' => $directPlay++,
                    'direct_stream' => $directStream++,
                    'transcode' => $transcode++,
                    default => null,
                };
                $bandwidth = $row['bandwidthKbps'] ?? null;
                $bitrate = $row['bitrateKbps'] ?? null;
                if (is_numeric($bandwidth) && $bandwidth >= 0) {
                    $kbps += (int) $bandwidth;
                    $bandwidthKnown++;
                } elseif (is_numeric($bitrate) && $bitrate >= 0) {
                    $kbps += (int) $bitrate;
                    $bandwidthKnown++;
                    $estimated++;
                }
                if (count($preview) < 8) {
                    $preview[] = [
                        'id' => $server['id'].':'.$row['key'],
                        'serverId' => $server['id'],
                        'server' => $server['name'],
                        'memberId' => $row['memberId'] ?? null,
                        'username' => $row['username'] ?? null,
                        'title' => $row['title'] ?? null,
                        'episode' => $row['episode'] ?? null,
                        'client' => $row['client'] ?? null,
                        'device' => $row['device'] ?? null,
                        'decision' => $row['decision'] ?? null,
                        'height' => $row['height'] ?? null,
                        'state' => $row['state'] ?? null,
                        'positionMs' => $row['positionMs'] ?? null,
                        'durationMs' => $row['durationMs'] ?? null,
                    ];
                }
            }
        }
        $names = User::query()->whereIn('id', array_filter(array_column($preview, 'memberId')))->pluck('name', 'id');
        foreach ($preview as &$row) {
            $row['member'] = isset($row['memberId']) ? ($names[$row['memberId']] ?? null) : null;
            unset($row['memberId']);
        }
        unset($row);

        return [
            'at' => $live['at'],
            'servers' => $servers->values()->all(),
            'totals' => [
                'streams' => $measured ? $streams : null,
                'measured' => $measured,
                'servers' => $servers->count(),
                'directPlay' => $measured ? $directPlay : null,
                'directStream' => $measured ? $directStream : null,
                'transcode' => $measured ? $transcode : null,
                'unknown' => $measured ? $streams - $directPlay - $directStream - $transcode : null,
                'bandwidthKbps' => $measured && $streams === 0 ? 0 : ($bandwidthKnown ? $kbps : null),
                'bandwidthKnown' => $bandwidthKnown,
                'estimated' => $estimated,
            ],
            'preview' => $preview,
            'currentRecords' => $currentRecords,
            'remaining' => max(0, $currentRecords - count($preview)),
            'historical' => $historical,
        ];
    }
}
