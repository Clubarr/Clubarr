<?php

namespace App\Automation;

/** Does something. Throws ActionFailed when it could not. */
abstract class Action extends Node
{
    public function kind(): string
    {
        return self::ACTION;
    }

    /**
     * Does it and says what was done (no secrets).
     *
     * @param  array<string, mixed>  $config
     * @return array{summary: string, data?: array<string, mixed>}
     */
    abstract public function run(RunContext $context, array $config): array;

    /**
     * What run() would do, for a dry-run. Reads, never changes anything.
     *
     * @param  array<string, mixed>  $config
     */
    abstract public function preview(RunContext $context, array $config): string;

    /**
     * The action's own fields; fields() adds the ones every action has.
     *
     * @return list<array<string, mixed>>
     */
    public function settings(): array
    {
        return [];
    }

    final public function fields(): array
    {
        return [
            ...$this->settings(),
            ['name' => 'attempts', 'label' => 'Attempts', 'type' => 'number', 'min' => 1, 'max' => 10, 'default' => 3, 'advanced' => true,
                'help' => 'How many times to try when a server does not answer, with a longer wait each time.'],
            ['name' => 'continue_on_error', 'label' => 'Go on if this fails', 'type' => 'boolean', 'default' => false, 'advanced' => true],
            ...($this->destructive() ? [['name' => 'require_approval', 'label' => 'Wait for an admin to approve', 'type' => 'boolean', 'default' => true,
                'help' => 'This step takes access away. The run waits on the automation page until an admin approves it.']] : []),
        ];
    }

    /** Seconds one attempt may take. */
    public function timeout(): int
    {
        return 60;
    }
}
