<?php

namespace App\Automation;

/** Starts a run. */
abstract class Trigger extends Node
{
    public function kind(): string
    {
        return self::TRIGGER;
    }

    /** "event", "schedule", "window" or "manual". */
    abstract public function type(): string;

    /**
     * What workflows.trigger_key holds for this configuration (the audit
     * action for events), so a matching workflow is found with one query.
     *
     * @param  array<string, mixed>  $config
     */
    public function triggerKey(array $config): ?string
    {
        return null;
    }
}
