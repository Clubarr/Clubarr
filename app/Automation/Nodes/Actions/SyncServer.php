<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Models\MediaServer;
use App\Services\ServerSync;
use App\Support\Permission;

/**
 * Checks a server and compares its users with Clubarr's (the same as the
 * sync every 15 minutes): users gone on the server are noted, and when many
 * are missing at once nothing is removed.
 */
final class SyncServer extends Action
{
    public function key(): string
    {
        return 'action.sync_server';
    }

    public function label(): string
    {
        return 'Sync a server';
    }

    public function description(): string
    {
        return 'Check a server and compare its users and libraries with Clubarr\'s.';
    }

    public function permissions(): array
    {
        return [Permission::SERVERS];
    }

    public function category(): string
    {
        return 'media';
    }

    public function settings(): array
    {
        return [['name' => 'server', 'label' => 'Server', 'type' => 'server', 'help' => 'Leave empty to use the server the run is about.', 'needs' => ['users.list']]];
    }

    /** @param array<string, mixed> $config */
    private function server(RunContext $context, array $config): MediaServer
    {
        $server = filled($config['server'] ?? null) ? MediaServer::query()->find((int) $config['server']) : $context->server();

        return $server ?? throw ActionFailed::permanent(__('Choose a server for this step.'));
    }

    public function run(RunContext $context, array $config): array
    {
        $server = $this->server($context, $config);
        if (! $server->is_enabled) {
            throw ActionFailed::permanent(__(':server is turned off in Clubarr.', ['server' => $server->name]));
        }
        $sync = app(ServerSync::class);
        $sync->check($server);
        $libraries = $sync->syncLibraries($server);
        $users = $sync->syncUsers($server);

        return ['summary' => $users['held']
            ? __(':server: :count users missing at once; nothing removed', ['server' => $server->name, 'count' => $users['missing']])
            : __(':server: :changed users updated, :missing gone, :libraries libraries', ['server' => $server->name, 'changed' => $users['changed'], 'missing' => $users['missing'], 'libraries' => $libraries]),
            'data' => $users + ['libraries' => $libraries]];
    }

    public function preview(RunContext $context, array $config): string
    {
        return __('Would sync :server', ['server' => $this->server($context, $config)->name]);
    }
}
