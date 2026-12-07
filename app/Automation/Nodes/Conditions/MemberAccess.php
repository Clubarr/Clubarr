<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Condition;
use App\Automation\RunContext;

/** A question about the member's access. */
final class MemberAccess extends Condition
{
    public function key(): string
    {
        return 'condition.member_access';
    }

    public function label(): string
    {
        return 'Member\'s access';
    }

    public function description(): string
    {
        return 'Check whether the member\'s access is active, ends soon, has ended, or is paused.';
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
            ['name' => 'check', 'label' => 'Is the member\'s access', 'type' => 'select', 'required' => true, 'default' => 'active',
                'options' => ['active' => 'Active', 'ends_within' => 'Ending within a number of days', 'ended' => 'Ended', 'disabled' => 'Disabled by an admin',
                    'self_paused' => 'Paused by the member', 'unlimited' => 'Without an end date']],
            ['name' => 'days', 'label' => 'Days', 'type' => 'number', 'min' => 0, 'max' => 365, 'default' => 7, 'show' => ['check' => 'ends_within']],
        ];
    }

    public function test(RunContext $context, array $config): bool
    {
        $member = $context->member();
        if ($member === null) {
            return false;
        }
        $ends = $member->access_expires_at;

        return match ($config['check'] ?? 'active') {
            'active' => $member->disabled_at === null && ! $member->hasAccessExpired(),
            'ends_within' => $ends !== null && $ends->isFuture() && $ends->lte(now()->addDays((int) ($config['days'] ?? 7))),
            'ended' => $member->hasAccessExpired(),
            'disabled' => $member->disabled_at !== null,
            'self_paused' => $member->self_pause_until !== null && $member->self_pause_until->isFuture(),
            'unlimited' => $ends === null,
            default => false,
        };
    }
}
