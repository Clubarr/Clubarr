<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Capabilities;
use App\Automation\Condition;
use App\Automation\RunContext;
use App\Models\MediaServer;

/** A question about a server: the run's server, or a chosen one. */
final class ServerState extends Condition
{
    public function key(): string
    {
        return 'condition.server_state';
    }

    public function label(): string
    {
        return 'Server';
    }

    public function description(): string
    {
        return 'Check whether a server is on and answering, its type, or what it can do.';
    }

    public function category(): string
    {
        return 'server';
    }

    public function fields(): array
    {
        return [
            ['name' => 'server', 'label' => 'Server', 'type' => 'server', 'help' => 'Leave empty to use the server the run is about.'],
            ['name' => 'check', 'label' => 'Is the server', 'type' => 'select', 'required' => true, 'default' => 'answering',
                'options' => ['answering' => 'On and answering', 'enabled' => 'Turned on in Clubarr', 'type' => 'Of a type', 'can' => 'Able to do something']],
            ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'show' => ['check' => 'type'],
                'options' => ['plex' => 'Plex', 'jellyfin' => 'Jellyfin', 'emby' => 'Emby', 'silo' => 'Silo']],
            ['name' => 'capability', 'label' => 'Able to', 'type' => 'select', 'show' => ['check' => 'can'], 'options' => Capabilities::LABELS],
        ];
    }

    public function test(RunContext $context, array $config): bool
    {
        $server = filled($config['server'] ?? null) ? MediaServer::query()->find((int) $config['server']) : $context->server();
        if ($server === null) {
            return false;
        }

        return match ($config['check'] ?? 'answering') {
            'answering' => $server->is_enabled && $server->last_error === null,
            'enabled' => $server->is_enabled,
            'type' => $server->type->value === ($config['type'] ?? null),
            'can' => Capabilities::has($server, (string) ($config['capability'] ?? '')),
            default => false,
        };
    }
}
