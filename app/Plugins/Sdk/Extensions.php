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

    /** @var array<string, array{plugin: string, resolve: Closure}> */
    private array $visualEffects = [];

    /** @var array<string, array{plugin: string, title: string, permission: ?string, content: Closure}> */
    private array $pages = [];

    /** @var array<string, array{plugin: string, verify: Closure, fingerprint: string}> */
    private array $webhooks = [];

    /** @var array<string, array{plugin: string, handler: Closure, version: string, checksum: ?string, fingerprint: string}> */
    private array $webhookHandlers = [];

    /** @var array<string, array{plugin: string, handler: Closure, version: string, checksum: ?string, fingerprint: string}> */
    private array $effectHandlers = [];

    /** @var array<string, array{plugin: string, handler: Closure, fingerprint: string}> */
    private array $effectReconcilers = [];

    /** @var array<string, array{plugin: string, area: string, page: string, key: string, label: string, fields: list<array{name: string, label: string, required: bool}>, permission: ?string, handler: Closure}> */
    private array $pageActions = [];

    /** @var array<string, Closure(): bool> */
    private array $lifecycleGuards = [];

    /** @var array<string, array{plugin: string, adapter: IntegrationAdapter}> */
    private array $integrations = [];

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

    /** @var array<string, array{plugin: string, label: string, check: Closure}> */
    private array $accessRules = [];

    /** @var array<string, array{plugin: string, label: string, check: Closure}> */
    private array $riskRules = [];

    /** @var array<string, array{plugin: string, label: string, run: Closure}> */
    private array $enforcementActions = [];

    /** @var list<array{plugin: string, handler: Closure}> */
    private array $securityHandlers = [];

    /** @var array<string, array{plugin: string, label: string, data: Closure}> */
    private array $securityWidgets = [];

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

    /** SDK 2: read-only check for explicit shutdown. False or failure blocks the operation. */
    public function lifecycleGuard(Closure $check): void
    {
        $this->need('lifecycle');
        $id = $this->plugin();
        if (isset($this->lifecycleGuards[$id])) {
            throw new RuntimeException('Duplicate lifecycle guard.');
        }
        $this->lifecycleGuards[$id] = $check;
    }

    /** @return (Closure(): bool)|null */
    public function lifecycleGuardFor(string $id): ?Closure
    {
        return $this->lifecycleGuards[$id] ?? null;
    }

    /** Read-only page rendered by the core shell. Admin pages require a known permission. */
    public function page(string $area, string $key, string $title, Closure $content, ?string $permission = null): void
    {
        $this->need('pages');
        if (! in_array($area, ['admin', 'member'], true) || ! preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $key)
            || trim($title) === '' || mb_strlen($title) > 120
            || ($area === 'admin' && ! in_array($permission, Permission::all(), true))
            || ($area === 'member' && $permission !== null)) {
            throw new RuntimeException('Invalid plugin page registration.');
        }
        $id = $area.':'.$this->key($key);
        if (isset($this->pages[$id])) {
            throw new RuntimeException('Duplicate plugin page.');
        }
        $this->pages[$id] = ['plugin' => $this->plugin(), 'title' => $title, 'permission' => $permission, 'content' => $content];
    }

    /** @return array{plugin: string, title: string, permission: ?string, content: Closure}|null */
    public function pageFor(string $area, string $plugin, string $key): ?array
    {
        return $this->pages[$area.':'.$plugin.':'.$key] ?? null;
    }

    /** @param list<mixed> $fields */
    public function pageAction(string $area, string $page, string $key, string $label, array $fields, Closure $handler, ?string $permission = null): void
    {
        $this->need('pages');
        $this->need('page.actions');
        if ($this->pageFor($area, $this->plugin(), $page) === null || ! preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $key)
            || trim($label) === '' || mb_strlen($label) > 120 || count($fields) > 20
            || ($area === 'admin' && ! in_array($permission, Permission::all(), true))
            || ($area === 'member' && $permission !== null)) {
            throw new RuntimeException('Invalid plugin page action.');
        }
        $normalized = [];
        foreach ($fields as $field) {
            if (! is_array($field) || ! is_string($field['name'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $field['name'])
                || ! is_string($field['label'] ?? null) || trim($field['label']) === '' || mb_strlen($field['label']) > 120
                || array_key_exists($field['name'], $normalized) || ! is_bool($field['required'] ?? false)) {
                throw new RuntimeException('Invalid plugin page action field.');
            }
            $normalized[$field['name']] = ['name' => $field['name'], 'label' => $field['label'], 'required' => $field['required'] ?? false];
        }
        $id = $area.':'.$this->key($page).':'.$key;
        if (isset($this->pageActions[$id])) {
            throw new RuntimeException('Duplicate plugin page action.');
        }
        $this->pageActions[$id] = ['plugin' => $this->plugin(), 'area' => $area, 'page' => $page, 'key' => $key, 'label' => $label,
            'fields' => array_values($normalized), 'permission' => $permission, 'handler' => $handler];
    }

    /** @return array<string, array{plugin: string, area: string, page: string, key: string, label: string, fields: list<array{name: string, label: string, required: bool}>, permission: ?string, handler: Closure}> */
    public function pageActionsFor(string $area, string $plugin, string $page): array
    {
        $actions = [];
        foreach ($this->pageActions as $action) {
            if ($action['area'] === $area && $action['plugin'] === $plugin && $action['page'] === $page) {
                $actions[$action['key']] = $action;
            }
        }

        return $actions;
    }

    /** Read-only provider-specific signature verifier returning a stable event identity or null. */
    public function webhook(string $key, Closure $verify): void
    {
        $this->need('webhooks');
        $this->need('lifecycle');
        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $key) || isset($this->webhooks[$this->key($key)])) {
            throw new RuntimeException('Invalid or duplicate plugin webhook.');
        }
        $context = $this->current ?? throw new RuntimeException('No plugin registration context.');
        $this->webhooks[$this->key($key)] = ['plugin' => $this->plugin(), 'verify' => $verify, 'fingerprint' => $context->record->runtimeFingerprint()];
    }

    /** @return array{plugin: string, verify: Closure, fingerprint: string}|null */
    public function webhookFor(string $plugin, string $key): ?array
    {
        return $this->webhooks[$plugin.':'.$key] ?? null;
    }

    /** A local transactional consumer. External side effects must use a separate durable outbox. */
    public function webhookHandler(string $key, Closure $handler): void
    {
        $this->need('webhooks');
        $this->need('lifecycle');
        $id = $this->key($key);
        if (! isset($this->webhooks[$id]) || isset($this->webhookHandlers[$id])) {
            throw new RuntimeException('Invalid or duplicate plugin webhook handler.');
        }
        $context = $this->current ?? throw new RuntimeException('No plugin registration context.');
        $this->webhookHandlers[$id] = ['plugin' => $this->plugin(), 'handler' => $handler, 'version' => $context->version(), 'checksum' => $context->record->checksum, 'fingerprint' => $context->record->runtimeFingerprint()];
    }

    /** @return array{plugin: string, handler: Closure, version: string, checksum: ?string, fingerprint: string}|null */
    public function webhookHandlerFor(string $plugin, string $key): ?array
    {
        return $this->webhookHandlers[$plugin.':'.$key] ?? null;
    }

    /** Register a post-commit effect handler. A normal return means verified completion. */
    public function effectHandler(string $kind, Closure $handler): void
    {
        $this->need('webhooks');
        $this->need('lifecycle');
        $id = $this->key($kind);
        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $kind) || isset($this->effectHandlers[$id])) {
            throw new RuntimeException('Invalid or duplicate effect handler.');
        }
        $context = $this->current ?? throw new RuntimeException('No plugin registration context.');
        $this->effectHandlers[$id] = ['plugin' => $this->plugin(), 'handler' => $handler, 'version' => $context->version(), 'checksum' => $context->record->checksum, 'fingerprint' => $context->record->runtimeFingerprint()];
    }

    /** @return array{plugin: string, handler: Closure, version: string, checksum: ?string, fingerprint: string}|null */
    public function effectHandlerFor(string $plugin, string $kind): ?array
    {
        return $this->effectHandlers[$plugin.':'.$kind] ?? null;
    }

    /** Read-only reconciliation. Only true means externally verified completion. */
    public function effectReconciler(string $kind, Closure $handler): void
    {
        $this->need('webhooks');
        $this->need('lifecycle');
        $id = $this->key($kind);
        if (! isset($this->effectHandlers[$id]) || isset($this->effectReconcilers[$id])) {
            throw new RuntimeException('Invalid or duplicate effect reconciler.');
        }
        $context = $this->current ?? throw new RuntimeException('No plugin registration context.');
        $this->effectReconcilers[$id] = ['plugin' => $this->plugin(), 'handler' => $handler, 'fingerprint' => $context->record->runtimeFingerprint()];
    }

    /** @return array{plugin: string, handler: Closure, fingerprint: string}|null */
    public function effectReconcilerFor(string $plugin, string $kind): ?array
    {
        return $this->effectReconcilers[$plugin.':'.$kind] ?? null;
    }

    public function workflowNode(Node $node): void
    {
        $this->need('workflow');
        if (! str_starts_with($node->key(), 'plugin.')) {
            throw new RuntimeException('Plugin workflow steps use keys starting with "plugin.".');
        }
        $this->nodes[] = ['plugin' => $this->plugin(), 'node' => $node];
    }

    /** Register a namespaced integration using declared plugin configuration fields. */
    public function integration(IntegrationAdapter $adapter): void
    {
        $this->need('integrations');
        $this->need('http');
        $context = $this->current ?? throw new RuntimeException('Register integrations from a plugin provider.');
        $fields = array_column((array) ($context->manifest->data['config'] ?? []), 'type', 'name');
        if (($fields[$adapter->urlField] ?? null) !== 'text' || ($fields[$adapter->secretField] ?? null) !== 'secret') {
            throw new RuntimeException('Integration address must be a text field and its credential a secret field.');
        }
        $key = 'plugin:'.$this->key($adapter->key);
        if (isset($this->integrations[$key])) {
            throw new RuntimeException('Duplicate integration adapter key.');
        }
        $this->integrations[$key] = ['plugin' => $this->plugin(), 'adapter' => $adapter];
    }

    /** @return array<string, array{plugin: string, adapter: IntegrationAdapter}> */
    public function integrations(): array
    {
        return $this->integrations;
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

    /** A custom access rule: $check(User, list<array> playbacks, mixed policy value) returns a message when broken, or null. Key: plugin:<id>:<key>. */
    public function accessRule(string $key, string $label, Closure $check): void
    {
        $this->need('security');
        $this->accessRules['plugin:'.$this->key($key)] = ['plugin' => $this->plugin(), 'label' => $label, 'check' => $check];
    }

    /** A custom sharing/risk signal: $check(User, Collection<PlaySession> 30 days) returns ['points' => 0–100, 'why' => text] or null. */
    public function riskRule(string $key, string $label, Closure $check): void
    {
        $this->need('security');
        $this->riskRules[$this->key($key)] = ['plugin' => $this->plugin(), 'label' => $label, 'check' => $check];
    }

    /** An enforcement action admins can put on a policy's ladder: $run(User, SecurityEvent, array violation) returns a summary. */
    public function enforcementAction(string $key, string $label, Closure $run): void
    {
        $this->need('security');
        $this->enforcementActions['plugin:'.$this->key($key)] = ['plugin' => $this->plugin(), 'label' => $label, 'run' => $run];
    }

    /** Called for every security event opened or seen again: $handler(SecurityEvent). */
    public function onSecurityEvent(Closure $handler): void
    {
        $this->need('security');
        $this->securityHandlers[] = ['plugin' => $this->plugin(), 'handler' => $handler];
    }

    /** A card on the Security Center (security.manage): $data() returns ['value' => …, 'detail' => …] or ['items' => …]. */
    public function securityWidget(string $key, string $label, Closure $data): void
    {
        $this->need('security');
        $this->securityWidgets[$this->key($key)] = ['plugin' => $this->plugin(), 'label' => $label, 'data' => $data];
    }

    /** @return array<string, array{plugin: string, label: string, check: Closure}> */
    public function accessRules(): array
    {
        return $this->accessRules;
    }

    /** @return array<string, array{plugin: string, label: string, check: Closure}> */
    public function riskRules(): array
    {
        return $this->riskRules;
    }

    /** @return array<string, array{plugin: string, label: string, run: Closure}> */
    public function enforcementActions(): array
    {
        return $this->enforcementActions;
    }

    /** @return list<array{plugin: string, handler: Closure}> */
    public function securityHandlers(): array
    {
        return $this->securityHandlers;
    }

    /** @return array<string, array{plugin: string, label: string, data: Closure}> */
    public function securityWidgets(): array
    {
        return $this->securityWidgets;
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

    /** Register a data-only visual effect resolver for public, member or admin surfaces. */
    public function visualEffect(string $key, Closure $resolve): void
    {
        $this->need('visual.effects');
        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $key) || isset($this->visualEffects[$this->key($key)])) {
            throw new RuntimeException('Invalid or duplicate visual effect.');
        }
        $this->visualEffects[$this->key($key)] = ['plugin' => $this->plugin(), 'resolve' => $resolve];
    }

    /** @return array<string, array{plugin: string, resolve: Closure}> */
    public function visualEffects(): array
    {
        return $this->visualEffects;
    }

    /** Takes away everything one plugin added (it failed, or was turned off). */
    public function forgetPlugin(string $plugin): void
    {
        unset($this->lifecycleGuards[$plugin]);
        $keep = fn (array $item) => $item['plugin'] !== $plugin;
        $this->pages = array_filter($this->pages, $keep);
        $this->visualEffects = array_filter($this->visualEffects, $keep);
        $this->webhooks = array_filter($this->webhooks, $keep);
        $this->webhookHandlers = array_filter($this->webhookHandlers, $keep);
        $this->effectHandlers = array_filter($this->effectHandlers, $keep);
        $this->effectReconcilers = array_filter($this->effectReconcilers, $keep);
        $this->pageActions = array_filter($this->pageActions, $keep);
        $this->nodes = array_values(array_filter($this->nodes, $keep));
        $this->widgets = array_filter($this->widgets, $keep);
        $this->integrations = array_filter($this->integrations, $keep);
        $this->navigation = array_values(array_filter($this->navigation, $keep));
        $this->analytics = array_filter($this->analytics, $keep);
        $this->reports = array_filter($this->reports, $keep);
        $this->apiRoutes = array_values(array_filter($this->apiRoutes, $keep));
        $this->hooks = array_map(fn ($list) => array_values(array_filter($list, $keep)), $this->hooks);
        $this->accessRules = array_filter($this->accessRules, $keep);
        $this->riskRules = array_filter($this->riskRules, $keep);
        $this->enforcementActions = array_filter($this->enforcementActions, $keep);
        $this->securityHandlers = array_values(array_filter($this->securityHandlers, $keep));
        $this->securityWidgets = array_filter($this->securityWidgets, $keep);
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
