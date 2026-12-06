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

    /** Seconds one attempt may take. */
    public function timeout(): int
    {
        return 60;
    }
}
