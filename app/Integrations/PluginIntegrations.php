<?php

namespace App\Integrations;

use App\Models\Plugin;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;

/** Resolves only currently registered, enabled extension adapters. */
final class PluginIntegrations
{
    /** @return array<string, PluginIntegrationConnection> */
    public static function connections(): array
    {
        if (Plugins::safeMode()) {
            return [];
        }
        $registered = app(Extensions::class)->integrations();
        if ($registered === []) {
            return [];
        }
        $plugins = Plugin::query()->where('type', 'extension')->where('state', Plugin::ENABLED)
            ->whereIn('id', array_unique(array_column($registered, 'plugin')))->get()->keyBy('id');
        $connections = [];
        foreach ($registered as $id => $entry) {
            $plugin = $plugins->get($entry['plugin']);
            if ($plugin === null) {
                continue;
            }
            $adapter = $entry['adapter'];
            $url = $plugin->config[$adapter->urlField] ?? null;
            $key = $plugin->config[$adapter->secretField] ?? null;
            $connections[$id] = new PluginIntegrationConnection($id, $entry['plugin'], $adapter, is_string($url) ? $url : '', is_string($key) ? $key : '');
        }

        return $connections;
    }

    public static function connection(string $id): ?PluginIntegrationConnection
    {
        return self::connections()[$id] ?? null;
    }
}
