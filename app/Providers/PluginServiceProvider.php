<?php

namespace App\Providers;

use App\Plugins\PluginBoot;
use App\Plugins\Sdk\Extensions;
use Illuminate\Support\ServiceProvider;

/** Boots enabled plugins (Phase 7). */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Extensions::class);
        $this->app->singleton(PluginBoot::class);
    }

    public function boot(): void
    {
        $this->app->make(PluginBoot::class)->bootAll();
    }
}
