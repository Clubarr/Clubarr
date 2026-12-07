<?php

namespace App\Automation\Nodes\Triggers;

use App\Automation\Trigger;
use Illuminate\Support\Carbon;

/** Starts on a schedule, with no member: every N minutes, daily at a time, or on chosen weekdays. */
final class ScheduleTrigger extends Trigger
{
    public function key(): string
    {
        return 'trigger.schedule';
    }

    public function type(): string
    {
        return 'schedule';
    }

    public function label(): string
    {
        return 'On a schedule';
    }

    public function description(): string
    {
        return 'Start every few minutes, every day at a time, or on chosen weekdays.';
    }

    public function fields(): array
    {
        return [
            ['name' => 'every', 'label' => 'Repeat', 'type' => 'select', 'required' => true, 'default' => 'daily',
                'options' => ['minutes' => 'Every few minutes', 'daily' => 'Every day', 'weekly' => 'On chosen weekdays']],
            ['name' => 'minutes', 'label' => 'Minutes between runs', 'type' => 'number', 'min' => 5, 'max' => 1440, 'default' => 60, 'show' => ['every' => 'minutes']],
            ['name' => 'time', 'label' => 'Time of day', 'type' => 'time', 'default' => '08:00', 'help' => 'In UTC, the server\'s clock.', 'show' => ['every' => ['daily', 'weekly']]],
            ['name' => 'weekdays', 'label' => 'Weekdays', 'type' => 'weekdays', 'default' => [1], 'show' => ['every' => 'weekly']],
        ];
    }

    public function validate(array $config): array
    {
        $errors = parent::validate($config);
        $every = $config['every'] ?? null;
        if ($every === 'minutes' && empty($config['minutes'])) {
            $errors[] = __(':field is required.', ['field' => __('Minutes between runs')]);
        }
        if (in_array($every, ['daily', 'weekly'], true) && empty($config['time'])) {
            $errors[] = __(':field is required.', ['field' => __('Time of day')]);
        }
        if ($every === 'weekly' && empty($config['weekdays'])) {
            $errors[] = __('Choose at least one day for :field.', ['field' => __('Weekdays')]);
        }

        return $errors;
    }

    /** @param array<string, mixed> $config */
    public function subjectFor(array $config): string
    {
        return 'none';
    }

    /**
     * The slot this moment belongs to, or null when nothing is due: each slot
     * runs once (it is part of the idempotency key).
     *
     * @param  array<string, mixed>  $config
     */
    public function slot(array $config, Carbon $now): ?string
    {
        $time = (string) ($config['time'] ?? '08:00');

        return match ($config['every'] ?? 'daily') {
            'minutes' => 'm'.intdiv($now->getTimestamp(), 60 * max(5, (int) ($config['minutes'] ?? 60))),
            'weekly' => in_array((int) $now->dayOfWeek, array_map('intval', (array) ($config['weekdays'] ?? [])), true) && $now->format('H:i') >= $time
                ? 'w'.$now->format('Y-m-d') : null,
            default => $now->format('H:i') >= $time ? 'd'.$now->format('Y-m-d') : null,
        };
    }

    /**
     * When it runs next, for the dashboard.
     *
     * @param  array<string, mixed>  $config
     */
    public function next(array $config, Carbon $now): ?Carbon
    {
        $every = $config['every'] ?? 'daily';
        if ($every === 'minutes') {
            $step = 60 * max(5, (int) ($config['minutes'] ?? 60));

            return Carbon::createFromTimestamp((intdiv($now->getTimestamp(), $step) + 1) * $step, $now->getTimezone());
        }
        [$h, $m] = array_map('intval', explode(':', (string) ($config['time'] ?? '08:00')) + [0, 0]);
        for ($day = 0; $day <= 7; $day++) {
            $at = $now->copy()->startOfDay()->addDays($day)->setTime($h, $m);
            if ($at->gt($now) && ($every !== 'weekly' || in_array((int) $at->dayOfWeek, array_map('intval', (array) ($config['weekdays'] ?? [])), true))) {
                return $at;
            }
        }

        return null;
    }
}
