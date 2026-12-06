<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Condition;
use App\Automation\RunContext;

/** Is the member in a group? */
final class MemberGroup extends Condition
{
    public function key(): string
    {
        return 'condition.member_group';
    }

    public function label(): string
    {
        return 'Member\'s group';
    }

    public function description(): string
    {
        return 'Check whether the member is in a group.';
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
        return [['name' => 'group', 'label' => 'Group', 'type' => 'group', 'required' => true]];
    }

    public function test(RunContext $context, array $config): bool
    {
        return (bool) $context->member()?->groups()->whereKey((int) ($config['group'] ?? 0))->exists();
    }
}
