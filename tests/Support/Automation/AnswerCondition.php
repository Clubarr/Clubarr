<?php

namespace Tests\Support\Automation;

use App\Automation\Condition;
use App\Automation\RunContext;

/** Test-only condition: answers what its config says. */
final class AnswerCondition extends Condition
{
    public function key(): string
    {
        return 'test.answer';
    }

    public function label(): string
    {
        return 'Answer';
    }

    public function fields(): array
    {
        return [['name' => 'answer', 'label' => 'Answer', 'type' => 'boolean', 'required' => true]];
    }

    public function test(RunContext $context, array $config): bool
    {
        if ($config['throw'] ?? false) {
            throw new \RuntimeException('Database went away');
        }

        return (bool) $config['answer'];
    }
}
