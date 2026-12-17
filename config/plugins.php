<?php

return [
    // Where installed plugins live. In Docker: /config/plugins (kept across updates).
    'path' => env('CLUBARR_PLUGINS_PATH', storage_path('app/plugins')),

    // Recovery mode: boot no plugin code (also when plugins/.safe-mode exists).
    'safe_mode' => (bool) env('CLUBARR_SAFE_MODE', false),

    // SDK 2 starts with lifecycle protection; SDK 1 remains supported.
    'sdk' => '2',
    'supported_sdks' => ['1', '2'],

    // Publisher keys (ed25519, base64) whose signatures make a plugin "verified",
    // besides those an admin adds under Plugins → Sources. None are built in.
    'trusted_keys' => array_filter(explode(',', (string) env('CLUBARR_PLUGIN_KEYS', ''))),

    // Limits for a plugin package.
    'max_package_bytes' => 20 * 1024 * 1024,
    'max_files' => 2000,
];
