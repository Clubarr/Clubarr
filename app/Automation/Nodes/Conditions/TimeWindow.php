<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Condition;
use App\Automation\RunContext;

/** Is it now within chosen weekdays and hours (the site's time zone)? */
final class TimeWindow extends Condition
{
    public function key(): string
    {
        return 'condition.time_window';
    }

    public function label(): string
    {
        return 'Time of day';
    }

    public function description(): string
    {
        return 'Check whether it is now within chosen weekdays and hours.';
    }

    public function category(): string
    {
        return 'logic';
    }

    public function fields(): array
    {
        return [
            ['name' => 'weekdays', 'label' => 'Weekdays', 'type' => 'weekdays', 'required' => true, 'default' => [1, 2, 3, 4, 5]],
            ['name' => 'from', 'label' => 'From', 'type' => 'time', 'required' => true, 'default' => '09:00', 'help' => 'In UTC, the server\'s clock.'],
            ['name' => 'to', 'label' => 'To', 'type' => 'time', 'required' => true, 'default' => '17:00'],
        ];
    }

    public function test(RunContext $context, array $config): bool
    {
        $now = now();
        $time = $now->format('H:i');
        $from = (string) ($config['from'] ?? '00:00');
        $to = (string) ($config['to'] ?? '23:59');
        $inHours = $from <= $to ? ($time >= $from && $time < $to) : ($time >= $from || $time < $to);

        return $inHours && in_array((int) $now->dayOfWeek, array_map('intval', (array) ($config['weekdays'] ?? [])), true);
    }
}
