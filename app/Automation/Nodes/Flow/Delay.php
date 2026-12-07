<?php

namespace App\Automation\Nodes\Flow;

use App\Automation\Node;

/** Waits, then goes on. The wait is kept in the database, so a restart does not lose it. */
final class Delay extends Node
{
    public function key(): string
    {
        return 'flow.delay';
    }

    public function kind(): string
    {
        return self::FLOW;
    }

    public function label(): string
    {
        return 'Wait';
    }

    public function description(): string
    {
        return 'Wait a while before the next step.';
    }

    public function fields(): array
    {
        return [
            ['name' => 'amount', 'label' => 'How long', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 365, 'default' => 1],
            ['name' => 'unit', 'label' => 'Unit', 'type' => 'select', 'required' => true, 'default' => 'hours',
                'options' => ['minutes' => 'Minutes', 'hours' => 'Hours', 'days' => 'Days']],
        ];
    }

    /** @param array<string, mixed> $config */
    public function seconds(array $config): int
    {
        return (int) ($config['amount'] ?? 1) * match ($config['unit'] ?? 'hours') {
            'minutes' => 60, 'days' => 86400, default => 3600,
        };
    }
}
