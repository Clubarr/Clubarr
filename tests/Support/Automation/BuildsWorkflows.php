<?php

namespace Tests\Support\Automation;

use App\Automation\Registry;
use App\Automation\Workflows;
use App\Models\Workflow;

/** Builds graphs and workflows for the automation tests. */
trait BuildsWorkflows
{
    protected function registerTestNodes(): void
    {
        RecordAction::reset();
        $registry = app(Registry::class);
        $registry->add(new RecordAction);
        $registry->add(new RecordAction(true, 'test.destructive'));
        $registry->add(new AnswerCondition);
        $registry->add(new ServerAction);
    }

    /**
     * A chain: trigger, then the given nodes one after the other.
     *
     * @param  array<string, mixed>  $trigger
     * @param  list<array{0: string, 1: array<string, mixed>}>  $steps
     * @return array<string, mixed>
     */
    protected function chain(string $triggerType, array $trigger, array $steps): array
    {
        $nodes = [['id' => 't', 'type' => $triggerType, 'config' => $trigger, 'position' => ['x' => 0, 'y' => 0]]];
        $edges = [];
        $previous = 't';
        foreach ($steps as $i => [$type, $config]) {
            $id = 'n'.$i;
            $nodes[] = ['id' => $id, 'type' => $type, 'config' => $config, 'position' => ['x' => 200 * ($i + 1), 'y' => 0]];
            $edges[] = ['id' => 'e'.$i, 'source' => $previous, 'target' => $id, 'branch' => null];
            $previous = $id;
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /** @param array<string, mixed> $graph */
    protected function workflow(array $graph, bool $enabled = true, string $name = 'Test'): Workflow
    {
        $workflows = app(Workflows::class);
        $workflow = $workflows->create($name, $graph);
        if ($enabled) {
            $workflows->enable($workflow->fresh());
        }

        return $workflow->fresh();
    }
}
