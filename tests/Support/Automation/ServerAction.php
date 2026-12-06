<?php

namespace Tests\Support\Automation;

use App\Automation\Action;
use App\Automation\RunContext;

/** Test-only action that needs a server able to change libraries, and a member. */
final class ServerAction extends Action
{
    public function key(): string
    {
        return 'test.server';
    }

    public function label(): string
    {
        return 'Server';
    }

    public function subject(): ?string
    {
        return 'user';
    }

    public function settings(): array
    {
        return [['name' => 'server', 'label' => 'Server', 'type' => 'server', 'required' => true, 'needs' => ['libraries.set']]];
    }

    public function run(RunContext $context, array $config): array
    {
        return ['summary' => 'ok'];
    }

    public function preview(RunContext $context, array $config): string
    {
        return 'would';
    }
}
