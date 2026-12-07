<?php

namespace App\Plugins;

use App\Models\AuditLog;
use App\Models\Plugin;
use App\Plugins\Sdk\Extensions;
use Throwable;

/** Hands audit entries to plugins that asked for them; a failing hook is recorded and never stops Clubarr. */
final class PluginHooks
{
    public function __construct(private Extensions $extensions) {}

    public function dispatch(AuditLog $entry): void
    {
        foreach ($this->extensions->hooksFor($entry->action) as $hook) {
            try {
                ($hook['handler'])($entry->action, $entry->subject_type, $entry->subject_id, (array) ($entry->meta ?? []));
            } catch (Throwable $e) {
                $plugin = Plugin::query()->find($hook['plugin']);
                if ($plugin !== null) {
                    PluginManager::fail($plugin, $e, 'hook '.$entry->action);
                }
            }
        }
    }
}
