<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Support\Permission;

/** An action on the member's user on a chosen server (or the run's server account). */
abstract class OnServerAccount extends Action
{
    public function permissions(): array
    {
        return [Permission::MEMBERS_MANAGE];
    }

    public function category(): string
    {
        return 'media';
    }

    public function subject(): string
    {
        return 'user';
    }

    /** @return list<string> what the chosen server must be able to do */
    abstract protected function needs(): array;

    public function settings(): array
    {
        return [['name' => 'server', 'label' => 'Server', 'type' => 'server', 'required' => true, 'needs' => $this->needs()]];
    }

    /** @param array<string, mixed> $config */
    protected function account(RunContext $context, array $config): ServerAccount
    {
        $member = $context->memberOrFail();
        $server = MediaServer::query()->find((int) ($config['server'] ?? 0)) ?? throw ActionFailed::permanent(__('The chosen server no longer exists.'));
        if (! $server->is_enabled) {
            throw ActionFailed::permanent(__(':server is turned off in Clubarr.', ['server' => $server->name]));
        }
        $account = $member->serverAccounts()->with('mediaServer', 'user')->where('media_server_id', $server->id)->first();

        return $account ?? throw ActionFailed::permanent(__(':name has no user on :server.', ['name' => $member->name, 'server' => $server->name]));
    }
}
