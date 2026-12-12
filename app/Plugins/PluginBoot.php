<?php

namespace App\Plugins;

use App\Models\Plugin;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin as PluginProvider;
use App\Plugins\Sdk\PluginContext;
use RuntimeException;
use Throwable;

/**
 * Starts enabled plugins on every request and command: language packs add
 * their lines, extensions load their own classes (only from their folder)
 * and register. One that throws is switched off with its error recorded;
 * Clubarr goes on without it. In recovery mode no plugin code runs.
 */
final class PluginBoot
{
    /** @var array<string, true> */
    private array $booted = [];

    public function __construct(private Extensions $extensions) {}

    public function bootAll(): void
    {
        foreach (Plugins::enabled('language') as $plugin) {
            $this->language($plugin);
        }
        if (Plugins::safeMode()) {
            return;
        }
        foreach (Plugins::enabled('extension') as $plugin) {
            $this->bootOne($plugin);
        }
    }

    /** Lets bootOne() start this plugin again (an update in the same request). */
    public function forget(string $id): void
    {
        unset($this->booted[$id]);
        app(Extensions::class)->forgetPlugin($id);
    }

    public function bootOne(Plugin $plugin, bool $throw = false): void
    {
        // Do not execute or mutate retired plugin records before the migration guard.
        if (PluginManager::retired($plugin->id)) {
            if ($throw) {
                throw new RuntimeException('This plugin has been retired.');
            }

            return;
        }
        if (isset($this->booted[$plugin->id]) || $plugin->type !== 'extension') {
            if ($plugin->type === 'language') {
                $this->language($plugin);
            }

            return;
        }
        if (Plugins::safeMode()) {
            throw new RuntimeException('Recovery mode is on: plugin code does not run.');
        }
        try {
            $manifest = $plugin->manifest();
            $this->autoload($plugin->id, (array) $manifest->data['autoload']);
            $class = $manifest->data['provider'];
            if (! class_exists($class) || ! is_subclass_of($class, PluginProvider::class)) {
                throw new RuntimeException($class.' was not found in the plugin, or does not extend '.PluginProvider::class.'.');
            }
            $context = new PluginContext($plugin, $manifest);
            $this->extensions->for($context, fn (Extensions $x) => (new $class($context))->register($x));
            if (in_array('lifecycle', $manifest->permissions(), true) && $this->extensions->lifecycleGuardFor($plugin->id) === null) {
                throw new RuntimeException('A protected plugin must register its lifecycle guard.');
            }
            $this->booted[$plugin->id] = true;
        } catch (Throwable $e) {
            $this->extensions->forgetPlugin($plugin->id);
            if ($throw) {
                throw $e;
            }
            PluginManager::fail($plugin, $e);
        }
    }

    private function language(Plugin $plugin): void
    {
        $file = (string) ($plugin->manifest['language']['file'] ?? '');
        $path = Plugins::dir($plugin->id).'/'.$file;
        if ($file !== '' && Manifest::safePath($file) && is_file($path)) {
            app('translator')->addJsonPath(dirname($path));
        }
    }

    /** @param array<string, string> $map namespace => folder inside the plugin */
    private function autoload(string $id, array $map): void
    {
        $root = realpath(Plugins::dir($id));
        if ($root === false) {
            throw new RuntimeException('The plugin folder is missing.');
        }
        spl_autoload_register(function (string $class) use ($map, $root) {
            foreach ($map as $namespace => $dir) {
                if (! str_starts_with($class, $namespace)) {
                    continue;
                }
                $file = realpath($root.'/'.trim($dir, '/').'/'.str_replace('\\', '/', substr($class, strlen($namespace))).'.php');
                // Only files inside the plugin's own folder.
                if ($file !== false && str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
                    require_once $file;
                }

                return;
            }
        });
    }
}
