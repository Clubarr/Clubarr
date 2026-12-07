<?php

namespace App\Plugins\Sdk;

use App\Models\Plugin as PluginRecord;
use App\Plugins\Manifest;
use App\Plugins\Plugins;

/** What a plugin knows about itself: its id, folder, manifest and the admin's configuration. */
final class PluginContext
{
    public function __construct(public readonly PluginRecord $record, public readonly Manifest $manifest) {}

    public function id(): string
    {
        return $this->record->id;
    }

    public function path(string $relative = ''): string
    {
        return Plugins::dir($this->record->id).($relative === '' ? '' : '/'.ltrim($relative, '/'));
    }

    public function version(): string
    {
        return $this->record->version;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return $this->record->config[$key] ?? $default;
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->manifest->permissions(), true);
    }
}
