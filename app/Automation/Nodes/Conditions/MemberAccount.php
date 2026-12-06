<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Condition;
use App\Automation\RunContext;
use App\Enums\AccountStatus;

/** Does the member have a user on a server, and in which state? */
final class MemberAccount extends Condition
{
    public function key(): string
    {
        return 'condition.member_account';
    }

    public function label(): string
    {
        return 'Member\'s server account';
    }

    public function description(): string
    {
        return 'Check whether the member has a user on a server, and its state.';
    }

    public function category(): string
    {
        return 'member';
    }

    public function subject(): string
    {
        return 'user';
    }

    public function fields(): array
    {
        return [
            ['name' => 'server', 'label' => 'Server', 'type' => 'server', 'required' => true],
            ['name' => 'state', 'label' => 'State', 'type' => 'select', 'required' => true, 'default' => 'active',
                'options' => ['any' => 'Has a user', 'active' => 'Active', 'pending' => 'Waiting for setup', 'disabled' => 'Disabled', 'none' => 'Has no user']],
        ];
    }

    public function test(RunContext $context, array $config): bool
    {
        $member = $context->member();
        if ($member === null) {
            return false;
        }
        $account = $member->serverAccounts()->where('media_server_id', (int) ($config['server'] ?? 0))->first();

        return match ($config['state'] ?? 'active') {
            'none' => $account === null,
            'any' => $account !== null,
            'active' => $account?->status === AccountStatus::Active,
            'pending' => $account?->status === AccountStatus::Pending,
            'disabled' => $account?->status === AccountStatus::Disabled,
            default => false,
        };
    }
}
