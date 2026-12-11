<?php

return [
    // The club's local time zone (Docker/Unraid TZ), for times admins set such as a policy's allowed hours.
    'timezone' => env('TZ', 'UTC'),

    // Official release images stamp the normalized tag at build time.
    // Source and non-release builds retain a semantic fallback for plugin compatibility.
    'version' => is_file(__DIR__.'/../.build-version') ? trim((string) file_get_contents(__DIR__.'/../.build-version')) : '1.1.0-dev',

    // The GitHub repository releases come from (the update check reads its public releases list).
    'repository' => 'Clubarr/Clubarr',

    // Megabytes all cached posters may take in the database together; the oldest go first (clubarr:prune-cache).
    'poster_cache_mb' => (int) env('CLUBARR_POSTER_CACHE_MB', 200),

    // Seconds Clubarr waits for a media server.
    'http_timeout' => (int) env('CLUBARR_HTTP_TIMEOUT', 15),

    // Opt-in safe-read circuit breaker and shared provider cooldowns.
    'integration_resilience' => (bool) env('CLUBARR_INTEGRATION_RESILIENCE', false),

    // Commerce test gateway (no real money). Development and test installations only.
    'commerce_fake_gateway' => (bool) env('CLUBARR_COMMERCE_FAKE_GATEWAY', false),

    // Only on a dedicated development installation with test members.
    'commerce_paypal_hosted_sandbox' => (bool) env('CLUBARR_COMMERCE_PAYPAL_HOSTED_SANDBOX', false),
    'commerce_paypal_merchant_probe' => (bool) env('CLUBARR_COMMERCE_PAYPAL_MERCHANT_PROBE', false),
    'commerce_provider_sandbox_checkout' => (bool) env('CLUBARR_COMMERCE_PROVIDER_SANDBOX_CHECKOUT', false),
    'commerce_sandbox_test_member_email' => env('CLUBARR_COMMERCE_SANDBOX_TEST_MEMBER_EMAIL', ''),
    'commerce_access_preflight' => (bool) env('CLUBARR_COMMERCE_ACCESS_PREFLIGHT', false),
    'commerce_sandbox_fulfilment' => (bool) env('CLUBARR_COMMERCE_SANDBOX_FULFILMENT', false),

    // Optional capacity configuration. Existing limits remain enforced even when this is off.
    // F8 invitation and gift delivery. Off until the shared fulfilment dispatcher is merged and verified.
    'commerce_invitation_fulfilment' => (bool) env('CLUBARR_COMMERCE_INVITATION_FULFILMENT', false),

    'commerce_zero_total' => (bool) env('CLUBARR_COMMERCE_ZERO_TOTAL', false),
    'commerce_sandbox_dispute_access' => (bool) env('CLUBARR_COMMERCE_SANDBOX_DISPUTE_ACCESS', false),
    'commerce_sandbox_admin_refunds' => (bool) env('CLUBARR_COMMERCE_SANDBOX_ADMIN_REFUNDS', false),
    'commerce_sandbox_refund_access' => (bool) env('CLUBARR_COMMERCE_SANDBOX_REFUND_ACCESS', false),
    'commerce_sandbox_dispute_actions' => (bool) env('CLUBARR_COMMERCE_SANDBOX_DISPUTE_ACTIONS', false),
    'commerce_capacity' => (bool) env('CLUBARR_COMMERCE_CAPACITY', false),
    // F5-7 plan changes at renewal; off until entitlement, capacity, F9 and sandbox tests pass (Clubarr-dev #27).
    'commerce_plan_changes' => (bool) env('CLUBARR_COMMERCE_PLAN_CHANGES', false),

    // Dedicated inbound webhook secrets. Empty or invalid means disabled.
    'inbound_webhooks' => [
        'seerr' => env('CLUBARR_WEBHOOK_SEERR_SECRET', ''),
        'sonarr' => env('CLUBARR_WEBHOOK_SONARR_SECRET', ''),
        'radarr' => env('CLUBARR_WEBHOOK_RADARR_SECRET', ''),
    ],

    // Where the one-time setup token is kept until the first admin exists.
    'setup_token_path' => env('CLUBARR_SETUP_TOKEN_PATH', storage_path('app/setup-token')),

    // Days before access ends that the member is told.
    'expiry_warning_days' => (int) env('CLUBARR_EXPIRY_WARNING_DAYS', 3),

    // Where the nightly database copies go (default: "backups" next to the database).
    'backup_path' => env('CLUBARR_BACKUP_PATH'),
];
