<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Enums\AccountStatus;
use App\Services\AccessManager;

final class DisableAccount extends OnServerAccount
{
    public function key(): string
    {
        return 'action.disable_account';
    }

    public function label(): string
    {
        return 'Disable on a server';
    }

    public function description(): string
    {
        return 'Stop the member watching on one server. Their user is kept and can be enabled again.';
    }

    public function destructive(): bool
    {
        return true;
    }

    protected function needs(): array
    {
        return ['users.disable'];
    }

    public function run(RunContext $context, array $config): array
    {
        $account = $this->account($context, $config);
        if ($account->status !== AccountStatus::Active) {
            return ['summary' => __('Already not active on :server', ['server' => $account->mediaServer->name])];
        }
        app(AccessManager::class)->disableOne($account, 'workflow');

        return ['summary' => __('Disabled on :server', ['server' => $account->mediaServer->name])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $account = $this->account($context, $config);

        return $account->status === AccountStatus::Active
            ? __('Would disable :user on :server', ['user' => $account->remote_username, 'server' => $account->mediaServer->name])
            : __('Nothing to do: not active on :server', ['server' => $account->mediaServer->name]);
    }
}
