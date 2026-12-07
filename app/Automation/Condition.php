<?php

namespace App\Automation;

/** A yes/no question; the run follows the "true" or the "false" edge. */
abstract class Condition extends Node
{
    public function kind(): string
    {
        return self::CONDITION;
    }

    /** @param array<string, mixed> $config */
    abstract public function test(RunContext $context, array $config): bool;
}
