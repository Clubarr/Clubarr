<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Condition;
use App\Automation\RunContext;
use App\Services\Requests;
use App\Support\Permission;

/** Saved request access and remaining local quota; never calls a provider. */
final class RequestQuota extends Condition
{
    public function key(): string
    {
        return 'condition.request_quota';
    }

    public function label(): string
    {
        return 'Member request quota';
    }

    public function description(): string
    {
        return 'Check saved request access and remaining quota, without checking remote availability.';
    }

    public function category(): string
    {
        return 'requests';
    }

    public function permissions(): array
    {
        return [Permission::REQUESTS];
    }

    public function subject(): string
    {
        return 'user';
    }

    public function fields(): array
    {
        return [
            ['name' => 'check', 'label' => 'Check', 'type' => 'select', 'required' => true, 'default' => 'exhausted',
                'options' => ['enabled' => 'Request access enabled', 'disabled' => 'Request access disabled', 'exhausted' => 'Quota exhausted', 'unlimited' => 'Unlimited quota', 'remaining_at_least' => 'Remaining quota at least']],
            ['name' => 'units', 'label' => 'Request units', 'type' => 'number', 'min' => 1, 'max' => 1000, 'default' => 1, 'show' => ['check' => 'remaining_at_least']],
        ];
    }

    public function test(RunContext $context, array $config): bool
    {
        $member = $context->member()?->fresh();
        if ($member === null || $member->is_admin) {
            return false;
        }
        $check = $config['check'] ?? 'exhausted';
        if ($check === 'enabled' || $check === 'disabled') {
            return $member->seerr_access === ($check === 'enabled');
        }
        if (! $member->seerr_access) {
            return false;
        }
        $remaining = app(Requests::class)->remaining($member);

        return match ($check) {
            'exhausted' => $remaining === 0,
            'unlimited' => $remaining === null,
            'remaining_at_least' => $remaining === null || $remaining >= (int) ($config['units'] ?? 1),
            default => false,
        };
    }
}
