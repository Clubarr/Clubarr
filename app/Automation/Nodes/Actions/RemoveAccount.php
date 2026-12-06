<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Services\AccessManager;

final class RemoveAccount extends OnServerAccount
{
    public function key(): string
    {
        return 'action.remove_account';
    }

    public function label(): string
    {
        return 'Remove from a server';
    }

    public function description(): string
    {
        return 'Delete the member\'s user on one server. This cannot be undone.';
    }

    public function destructive(): bool
    {
        return true;
    }

    protected function needs(): array
    {
        return ['users.delete'];
    }

    public function run(RunContext $context, array $config): array
    {
        $account = $this->account($context, $config);
        $server = $account->mediaServer->name;
        app(AccessManager::class)->removeOne($account);

        return ['summary' => __('Removed from :server', ['server' => $server])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $account = $this->account($context, $config);

        return __('Would delete the user :user on :server', ['user' => $account->remote_username, 'server' => $account->mediaServer->name]);
    }
}
