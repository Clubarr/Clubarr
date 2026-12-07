<?php

namespace App\Plugins\Sdk;

use App\Automation\Node;
use App\Support\Permission;
use Closure;
use RuntimeException;

/**
 * Everything plugins added, kept for the rest of the request. Each method
 * checks the plugin declared the permission it needs; a plugin that asks
 * for more fails to boot (and is switched off) instead.
 */
final class Extensions
{
    private ?PluginContext $current = null;

    /** @var list<array{plugin: string, node: Node}> */
    private array $nodes = [];

    /** @var array<string, array{plugin: string, label: string, permission: string, data: Closure}> */
    private array $widgets = [];

    /** @var list<array{plugin: string, area: string, key: string, label: string, url: string, permission: string|null}> */
    private array $navigation = [];

    /** @var array<string, list<array{plugin: string, handler: Closure}>> */
    private array $hooks = [];

    /** @var array<string, array{plugin: string, label: string, data: Closure}> */
    private array $analytics = [];

    /** @var array<string, array{plugin: string, label: string, data: Closure}> */
    private array $reports = [];

    /** @var list<array{plugin: string, method: string, path: string, scope: string, action: Closure}> */
    private array $apiRoutes = [];

    /** Runs a plugin's register() with it as the one registering. */
    public function for(PluginContext $context, Closure $register): void
    {
        $this->current = $context;
        try {
            $register($this);
        } finally {
            $this->current = null;
        }
    }

    public function workflowNode(Node $node): void
    {
        $this->need('workflow');
        if (! str_starts_with($node->key(), 'plugin.')) {
            throw new RuntimeException('Plugin workflow steps use keys starting with "plugin.".');
        }
        $this->nodes[] = ['plugin' => $this->plugin(), 'node' => $node];
    }

    /** A dashboard widget: $data returns ['value' => …] or ['items' => [[label, value]…]] or ['text' => …]. */
    public function widget(string $key, string $label, Closure $data, string $permission = Permission::STATISTICS): void
    {
        $this->need('widgets');
        $this->widgets[$this->key($key)] = ['plugin' => $this->plugin(), 'label' => $label, 'permission' => $permission, 'data' => $data];
    }

    /** A link in the admin or member navigation (to a plugin page or an https address). */
    public function navigation(string $area, string $key, string $label, string $url, ?string $permission = null): void
    {
        $this->need('navigation');
        if (! in_array($area, ['admin', 'member'], true) || (! str_starts_with($url, '/') && ! str_starts_with($url, 'https://')) || str_starts_with($url, '//')) {
            throw new RuntimeException('Navigation needs area admin or member and a /path or https address.');
        }
        $this->navigation[] = ['plugin' => $this->plugin(), 'area' => $area, 'key' => $this->key($key), 'label' => $label, 'url' => $url, 'permission' => $permission];
    }

    /** Runs when Clubarr writes an audit entry with this action ("*" for all); gets the entry's action, subject and details. */
    public function on(string $action, Closure $handler): void
    {
        $this->need('hooks');
        $this->hooks[$action][] = ['plugin' => $this->plugin(), 'handler' => $handler];
    }

    /** A card on the analytics overview: $data(Period) returns ['value' => …, 'detail' => …] or ['items' => …]. */
    public function analyticsCard(string $key, string $label, Closure $data): void
    {
        $this->need('analytics');
        $this->analytics[$this->key($key)] = ['plugin' => $this->plugin(), 'label' => $label, 'data' => $data];
    }

    /** A section in reports: $data(Period) returns a flat array of metric => value. */
    public function reportSection(string $key, string $label, Closure $data): void
    {
        $this->need('reports');
        $this->reports[$this->key($key)] = ['plugin' => $this->plugin(), 'label' => $label, 'data' => $data];
    }

    /** An API endpoint under /api/v1/plugins/<vendor>/<name>/<path>, for API keys with $scope. */
    public function apiRoute(string $method, string $path, string $scope, Closure $action): void
    {
        $this->need('api.routes');
        if (! in_array($method, ['GET', 'POST'], true) || ! preg_match('#^[a-z0-9/-]{1,80}$#', $path)) {
            throw new RuntimeException('API routes are GET or POST with a simple path.');
        }
        $this->apiRoutes[] = ['plugin' => $this->plugin(), 'method' => $method, 'path' => trim($path, '/'), 'scope' => $scope, 'action' => $action];
    }

    /** @return list<Node> */
    public function nodes(): array
    {
        return array_column($this->nodes, 'node');
    }

    /** @return array<string, array{plugin: string, label: string, permission: string, data: Closure}> */
    public function widgets(): array
    {
        return $this->widgets;
    }

    /** @return list<array{plugin: string, area: string, key: string, label: string, url: string, permission: string|null}> */
    public function navigationFor(string $area): array
    {
        return array_values(array_filter($this->navigation, fn ($n) => $n['area'] === $area));
    }

    /** @return list<array{plugin: string, handler: Closure}> */
    public function hooksFor(string $action): array
    {
        return [...($this->hooks[$action] ?? []), ...($this->hooks['*'] ?? [])];
    }

    /** @return array<string, array{plugin: string, label: string, data: Closure}> */
    public function analyticsCards(): array
    {
        return $this->analytics;
    }

    /** @return array<string, array{plugin: string, label: string, data: Closure}> */
    public function reportSections(): array
    {
        return $this->reports;
    }

    /** @return list<array{plugin: string, method: string, path: string, scope: string, action: Closure}> */
    public function apiRoutes(): array
    {
        return $this->apiRoutes;
    }

    /** Takes away everything one plugin added (it failed, or was turned off). */
    public function forgetPlugin(string $plugin): void
    {
        $keep = fn (array $item) => $item['plugin'] !== $plugin;
        $this->nodes = array_values(array_filter($this->nodes, $keep));
        $this->widgets = array_filter($this->widgets, $keep);
        $this->navigation = array_values(array_filter($this->navigation, $keep));
        $this->analytics = array_filter($this->analytics, $keep);
        $this->reports = array_filter($this->reports, $keep);
        $this->apiRoutes = array_values(array_filter($this->apiRoutes, $keep));
        $this->hooks = array_map(fn ($list) => array_values(array_filter($list, $keep)), $this->hooks);
    }

    private function need(string $permission): void
    {
        $context = $this->current ?? throw new RuntimeException('Extensions are added from a plugin\'s register().');
        if (! $context->can($permission)) {
            throw new RuntimeException(sprintf('The plugin %s did not declare the permission "%s" in plugin.json.', $context->id(), $permission));
        }
    }

    private function plugin(): string
    {
        return $this->current?->id() ?? '?';
    }

    private function key(string $key): string
    {
        return $this->plugin().':'.$key;
    }
}
