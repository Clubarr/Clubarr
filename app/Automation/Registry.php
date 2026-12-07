<?php

namespace App\Automation;

use InvalidArgumentException;

/** Every node type the engine knows. The builder's palette comes from here. */
final class Registry
{
    /** @var array<string, Node> */
    private array $nodes = [];

    /** @param iterable<Node> $nodes */
    public function __construct(iterable $nodes = [])
    {
        foreach ($nodes as $node) {
            $this->add($node);
        }
    }

    public function add(Node $node): void
    {
        $this->nodes[$node->key()] = $node;
    }

    public function has(string $type): bool
    {
        return isset($this->nodes[$type]);
    }

    public function get(string $type): Node
    {
        return $this->nodes[$type] ?? throw new InvalidArgumentException('Unknown node type '.$type);
    }

    /** @return array<string, Node> */
    public function all(): array
    {
        return $this->nodes;
    }

    /** @return list<array<string, mixed>> */
    public function catalogue(): array
    {
        return array_values(array_map(fn (Node $node) => $node->describe(), $this->nodes));
    }
}
