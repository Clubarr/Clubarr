<?php

namespace App\Automation\Nodes\Triggers;

use App\Automation\Trigger;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Starts once per member when their access is about to end (reminders) or
 * ended a while ago (grace periods). Checked every minute by the scheduler;
 * a new end date starts it again (the date is part of the key).
 */
final class MembershipWindowTrigger extends Trigger
{
    public function key(): string
    {
        return 'trigger.membership_window';
    }

    public function type(): string
    {
        return 'window';
    }

    public function label(): string
    {
        return 'Around a membership\'s end';
    }

    public function description(): string
    {
        return 'Start for each member a number of days before their access ends, or after it ended.';
    }

    public function subject(): string
    {
        return 'user';
    }

    public function fields(): array
    {
        return [
            ['name' => 'when', 'label' => 'When', 'type' => 'select', 'required' => true, 'default' => 'before',
                'options' => ['before' => 'Before access ends', 'after' => 'After access ended']],
            ['name' => 'days', 'label' => 'Days', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 365, 'default' => 7],
        ];
    }

    /** @param array<string, mixed> $config */
    public function subjectFor(array $config): string
    {
        return 'user';
    }

    /**
     * Members in the window now. Only end dates up to a week past the window
     * count, so turning a workflow on does not reach years back.
     *
     * @param  array<string, mixed>  $config
     * @return Builder<User>
     */
    public function members(array $config, Carbon $now): Builder
    {
        $days = (int) ($config['days'] ?? 7);
        $query = User::query()->where('is_admin', false)->whereNotNull('access_expires_at');

        return ($config['when'] ?? 'before') === 'after'
            ? $query->where('access_expires_at', '<=', $now->copy()->subDays($days))->where('access_expires_at', '>', $now->copy()->subDays($days + 7))
            : $query->where('access_expires_at', '>', $now)->where('access_expires_at', '<=', $now->copy()->addDays($days));
    }
}
