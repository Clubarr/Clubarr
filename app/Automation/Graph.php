<?php

namespace App\Automation;

use App\Models\MediaServer;
use App\Models\MemberGroup;

/**
 * A workflow's nodes and edges: {nodes: [{id, type, config, position}],
 * edges: [{id, source, target, branch}]}. branch is "true" or "false" on an
 * edge leaving a condition and null elsewhere.
 */
final class Graph
{
    public const MAX_NODES = 60;

    public const MAX_EDGES = 200;

    /**
     * @param  array<string, array{id: string, type: string, config: array<string, mixed>, position: array{x: float, y: float}}>  $nodes
     * @param  list<array{id: string, source: string, target: string, branch: string|null}>  $edges
     */
    private function __construct(public readonly array $nodes, public readonly array $edges) {}

    /** @param array<string, mixed> $graph */
    public static function from(array $graph): self
    {
        $nodes = [];
        foreach (array_slice((array) ($graph['nodes'] ?? []), 0, self::MAX_NODES + 1) as $node) {
            if (! is_array($node) || ! is_string($node['id'] ?? null) || ! is_string($node['type'] ?? null)) {
                continue;
            }
            $id = mb_substr($node['id'], 0, 64);
            $nodes[$id] = [
                'id' => $id, 'type' => mb_substr($node['type'], 0, 64),
                'config' => is_array($node['config'] ?? null) ? $node['config'] : [],
                'position' => ['x' => (float) ($node['position']['x'] ?? 0), 'y' => (float) ($node['position']['y'] ?? 0)],
            ];
        }
        $edges = [];
        foreach (array_slice((array) ($graph['edges'] ?? []), 0, self::MAX_EDGES + 1) as $i => $edge) {
            if (is_array($edge) && is_string($edge['source'] ?? null) && is_string($edge['target'] ?? null)) {
                $branch = $edge['branch'] ?? null;
                $edges[] = ['id' => is_string($edge['id'] ?? null) ? mb_substr($edge['id'], 0, 64) : 'e'.$i, 'source' => $edge['source'], 'target' => $edge['target'],
                    'branch' => in_array($branch, ['true', 'false'], true) ? $branch : null];
            }
        }

        return new self($nodes, $edges);
    }

    /** @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return ['nodes' => array_values($this->nodes), 'edges' => $this->edges];
    }

    /** @return array{id: string, type: string, config: array<string, mixed>, position: array{x: float, y: float}}|null */
    public function trigger(Registry $registry): ?array
    {
        foreach ($this->nodes as $node) {
            if ($registry->has($node['type']) && $registry->get($node['type']) instanceof Trigger) {
                return $node;
            }
        }

        return null;
    }

    /** @return list<string> the nodes an edge leads to from $id, for a condition only the edges of its answer */
    public function next(string $id, ?string $branch = null): array
    {
        return array_values(array_map(fn (array $e) => $e['target'], array_filter($this->edges,
            fn (array $e) => $e['source'] === $id && ($branch === null || $e['branch'] === $branch))));
    }

    /**
     * Everything wrong with the graph, by node id ('' for the whole graph).
     *
     * @return array<string, list<string>>
     */
    public function errors(Registry $registry): array
    {
        $errors = [];
        $add = function (string $node, string $message) use (&$errors) {
            $errors[$node][] = $message;
        };
        if (count($this->edges) > self::MAX_EDGES) {
            $add('', __('A workflow can have at most :count connections.', ['count' => self::MAX_EDGES]));
        }
        if (count($this->nodes) > self::MAX_NODES) {
            $add('', __('A workflow can have at most :count steps.', ['count' => self::MAX_NODES]));
        }
        $triggers = [];
        $actions = 0;
        foreach ($this->nodes as $id => $node) {
            if (! $registry->has($node['type'])) {
                $add($id, __('This kind of step is not known.'));

                continue;
            }
            $type = $registry->get($node['type']);
            $triggers = $type instanceof Trigger ? [...$triggers, $id] : $triggers;
            $actions += $type instanceof Action ? 1 : 0;
            foreach ($type->validate($node['config']) as $message) {
                $add($id, $message);
            }
            foreach ($this->references($type, $node['config']) as $message) {
                $add($id, $message);
            }
        }
        if (count($triggers) !== 1) {
            $add('', count($triggers) === 0 ? __('Add a trigger: what starts the workflow.') : __('A workflow has exactly one trigger.'));
        }
        if ($actions === 0) {
            $add('', __('Add at least one action.'));
        }
        foreach ($this->edges as $edge) {
            if (! isset($this->nodes[$edge['source']], $this->nodes[$edge['target']])) {
                $add('', __('A connection points to a step that is not there.'));

                continue;
            }
            $source = $registry->has($this->nodes[$edge['source']]['type']) ? $registry->get($this->nodes[$edge['source']]['type']) : null;
            if (in_array($edge['target'], $triggers, true)) {
                $add($edge['target'], __('Nothing can lead into the trigger.'));
            }
            if ($source instanceof Condition && $edge['branch'] === null) {
                $add($edge['source'], __('Connect a condition from its "yes" or "no" side.'));
            }
            if ($source !== null && ! $source instanceof Condition && $edge['branch'] !== null) {
                $add($edge['source'], __('Only a condition has "yes" and "no" sides.'));
            }
        }
        if ($this->hasCycle()) {
            $add('', __('The steps go round in a circle. A workflow must always reach an end.'));
        }
        if (count($triggers) === 1) {
            $reached = $this->reachable($triggers[0]);
            foreach (array_keys($this->nodes) as $id) {
                if (! isset($reached[$id])) {
                    $add($id, __('This step is not connected to the trigger, so it never runs.'));
                }
            }
            $this->checkSubjects($registry, $triggers[0], $add);
        }

        return $errors;
    }

    /** @return list<string> every staff permission the graph's steps need */
    public function permissions(Registry $registry): array
    {
        $needed = [];
        foreach ($this->nodes as $node) {
            if ($registry->has($node['type'])) {
                $needed = [...$needed, ...$registry->get($node['type'])->permissions()];
            }
        }

        return array_values(array_unique($needed));
    }

    public function valid(Registry $registry): bool
    {
        return $this->errors($registry) === [];
    }

    /**
     * Servers and groups a step points at must exist, and a server must be
     * able to do what the step asks of it.
     *
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    private function references(Node $type, array $config): array
    {
        $errors = [];
        foreach ($type->fields() as $field) {
            $value = $config[$field['name']] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if ($field['type'] === 'server') {
                $server = MediaServer::query()->find((int) $value);
                if ($server === null) {
                    $errors[] = __('The chosen server no longer exists. Choose another.');

                    continue;
                }
                foreach ($field['needs'] ?? [] as $capability) {
                    if (! Capabilities::has($server, $capability)) {
                        $errors[] = __(':server can\'t do this: :capability.', ['server' => $server->name, 'capability' => __(Capabilities::LABELS[$capability] ?? $capability)]);
                    }
                }
            }
            if ($field['type'] === 'group' && ! MemberGroup::query()->whereKey((int) $value)->exists()) {
                $errors[] = __('The chosen group no longer exists. Choose another.');
            }
        }

        return $errors;
    }

    /** @param callable(string, string): void $add */
    private function checkSubjects(Registry $registry, string $trigger, callable $add): void
    {
        $type = $registry->get($this->nodes[$trigger]['type']);
        $gives = $type instanceof Trigger ? $this->subjectOf($type, $this->nodes[$trigger]['config']) : null;
        foreach ($this->nodes as $id => $node) {
            if ($id === $trigger || ! $registry->has($node['type'])) {
                continue;
            }
            $needs = $registry->get($node['type'])->subject();
            if ($needs !== null && $gives !== null && $gives !== 'any' && $needs !== $gives) {
                $add($id, $needs === 'user' ? __('This step needs a member, and this trigger does not give one.') : __('This step needs a server, and this trigger does not give one.'));
            }
        }
    }

    /** @param array<string, mixed> $config */
    private function subjectOf(Trigger $trigger, array $config): ?string
    {
        return method_exists($trigger, 'subjectFor') ? $trigger->subjectFor($config) : $trigger->subject();
    }

    /** @return array<string, true> */
    private function reachable(string $from): array
    {
        $seen = [$from => true];
        $queue = [$from];
        while ($queue !== []) {
            foreach ($this->next(array_shift($queue)) as $to) {
                if (! isset($seen[$to]) && isset($this->nodes[$to])) {
                    $seen[$to] = true;
                    $queue[] = $to;
                }
            }
        }

        return $seen;
    }

    private function hasCycle(): bool
    {
        $state = [];
        $visit = function (string $id) use (&$visit, &$state): bool {
            $state[$id] = 1;
            foreach ($this->next($id) as $to) {
                if (($state[$to] ?? 0) === 1 || (($state[$to] ?? 0) === 0 && isset($this->nodes[$to]) && $visit($to))) {
                    return true;
                }
            }
            $state[$id] = 2;

            return false;
        };
        foreach (array_keys($this->nodes) as $id) {
            if (($state[$id] ?? 0) === 0 && $visit($id)) {
                return true;
            }
        }

        return false;
    }
}
