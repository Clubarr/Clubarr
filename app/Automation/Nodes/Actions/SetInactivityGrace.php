<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Services\Audit;

/** Keeps the inactivity rules away from the member for some days (e.g. after they come back). */
final class SetInactivityGrace extends OnMember
{
    public function key(): string
    {
        return 'action.inactivity_grace';
    }

    public function label(): string
    {
        return 'Give an inactivity grace period';
    }

    public function description(): string
    {
        return 'Keep the inactivity rules from warning or pausing the member for a number of days.';
    }

    public function settings(): array
    {
        return [['name' => 'days', 'label' => 'Days', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 365, 'default' => 14]];
    }

    public function run(RunContext $context, array $config): array
    {
        $member = $context->memberOrFail();
        $until = now()->addDays((int) $config['days']);
        $member->forceFill(['inactivity_grace_until' => $until])->save();
        Audit::log('member.inactivity_exception_changed', $member, ['grace_until' => $until->toDateString(), 'by' => 'workflow']);

        return ['summary' => __('No inactivity rules until :date', ['date' => $until->translatedFormat('j F Y')])];
    }

    public function preview(RunContext $context, array $config): string
    {
        return __('Would keep inactivity rules away until :date', ['date' => now()->addDays((int) $config['days'])->translatedFormat('j F Y')]);
    }
}
