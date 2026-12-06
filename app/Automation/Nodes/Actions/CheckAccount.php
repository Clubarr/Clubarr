<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Enums\AccountStatus;
use App\Services\MemberServerSupport;

/** Checks the member's user on a server against the server (and confirms a pending set-up). Only reads, except confirming. */
final class CheckAccount extends OnServerAccount
{
    public function key(): string
    {
        return 'action.check_account';
    }

    public function label(): string
    {
        return 'Check access on a server';
    }

    public function description(): string
    {
        return 'Compare what Clubarr has for the member with what the server says, and confirm a finished set-up.';
    }

    protected function needs(): array
    {
        return ['users.list'];
    }

    public function run(RunContext $context, array $config): array
    {
        $account = $this->account($context, $config);
        $message = app(MemberServerSupport::class)->check($account);
        $state = $account->fresh()?->status;
        if ($state === null) {
            throw ActionFailed::permanent(__('The user is gone from Clubarr.'));
        }

        return ['summary' => $message, 'data' => ['status' => $state->value, 'pending' => $state === AccountStatus::Pending]];
    }

    public function preview(RunContext $context, array $config): string
    {
        $account = $this->account($context, $config);

        return __('Would check :user on :server (now :state)', ['user' => $account->remote_username ?? $account->user->name, 'server' => $account->mediaServer->name, 'state' => $account->status->value]);
    }
}
