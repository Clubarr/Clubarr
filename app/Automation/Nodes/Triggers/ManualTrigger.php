<?php

namespace App\Automation\Nodes\Triggers;

use App\Automation\Trigger;

/** Starts only when an admin runs it, for one member or for none. */
final class ManualTrigger extends Trigger
{
    public function key(): string
    {
        return 'trigger.manual';
    }

    public function type(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'When an admin runs it';
    }

    public function description(): string
    {
        return 'Start by hand from the workflow page, for one member.';
    }

    /** @param array<string, mixed> $config */
    public function subjectFor(array $config): string
    {
        return 'any';
    }
}
