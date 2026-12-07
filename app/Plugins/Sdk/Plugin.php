<?php

namespace App\Plugins\Sdk;

/**
 * SDK 1: a plugin's provider extends this. register() adds what the plugin
 * offers through $extensions (each needs the matching permission in
 * plugin.json). Plugin code runs with Clubarr's full rights: it is trusted
 * code, not sandboxed.
 */
abstract class Plugin
{
    public function __construct(protected PluginContext $context) {}

    abstract public function register(Extensions $extensions): void;
}
