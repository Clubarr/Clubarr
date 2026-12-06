<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Enums\AccountStatus;
use App\Services\AccessManager;

final class EnableAccount extends OnServerAccount
{
    public function key(): string
    {
        return 'action.enable_account';
    }

    public function label(): string
    {
        return 'Enable on a server';
    }

    public function description(): string
    {
        return 'Let the member watch on one server again.';
    }

    protected function needs(): array
    {
        return ['users.enable'];
    }

    public function run(RunContext $context, array $config): array
    {
        $account = $this->account($context, $config);
        if ($account->status !== AccountStatus::Disabled) {
            return ['summary' => __('Nothing to enable on :server', ['server' => $account->mediaServer->name])];
        }
        // Not hasActiveAccess(): that needs an active account, and this may be the member's last one.
        if ($account->user->disabled_at !== null || $account->user->hasAccessExpired()) {
            throw ActionFailed::permanent(__(':name has no active access; enable the member first.', ['name' => $account->user->name]));
        }
        app(AccessManager::class)->enableOne($account);

        return ['summary' => __('Enabled on :server', ['server' => $account->mediaServer->name])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $account = $this->account($context, $config);

        return $account->status === AccountStatus::Disabled
            ? __('Would enable :user on :server', ['user' => $account->remote_username, 'server' => $account->mediaServer->name])
            : __('Nothing to do: not disabled on :server', ['server' => $account->mediaServer->name]);
    }
}
