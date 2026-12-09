<?php

namespace App\Analytics;

use App\Enums\ServerType;
use App\Integrations\Tracearr;
use App\Models\MediaServer;
use Illuminate\Support\Str;

/** Sanitized inventory, not automatic trust in a matching display name. */
final class TracearrServerMapping
{
    /** @return list<array{id: string, name: string, status: string, assigned: bool}> */
    public function options(Tracearr $client, ServerType $type, ?MediaServer $server = null): array
    {
        $assigned = MediaServer::query()->whereNotNull('tracearr_server_id')->get(['id', 'tracearr_server_id'])
            ->filter(fn (MediaServer $local) => $local->id !== $server?->id)->pluck('tracearr_server_id')->all();
        $options = [];
        foreach ($client->monitoringServers() as $row) {
            if (($row['server_type'] ?? null) !== $type->value || ($row['historical'] ?? null) !== false
                || ! is_string($row['server_id'] ?? null) || ! Str::isUuid($row['server_id']) || ! is_string($row['server_name'] ?? null)) {
                continue;
            }
            $options[] = [
                'id' => $row['server_id'],
                'name' => mb_substr($row['server_name'], 0, 120),
                'status' => in_array($row['status'] ?? null, ['up', 'down', 'unknown'], true) ? $row['status'] : 'unknown',
                'assigned' => in_array($row['server_id'], $assigned, true),
            ];
        }

        return $options;
    }
}
