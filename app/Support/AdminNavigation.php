<?php

namespace App\Support;

use App\Commerce\CommerceMode;
use App\Http\Middleware\AuthorizeAdminRoute;
use App\Models\User;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;

/** Built-in navigation identifiers, using the same permission map as the routes. */
final class AdminNavigation
{
    public const GROUPS = ['people', 'commerce', 'commerce-billing', 'commerce-setup', 'media', 'insights', 'community', 'mail', 'website', 'system', 'security', 'automation', 'from-plugins'];

    private const DEFAULT_CLOSED = self::GROUPS;

    private const ROUTES = [
        'overview' => 'overview',
        'members' => 'members',
        'member-groups' => 'groups',
        'invitations' => 'invitations',
        'commerce-settings' => 'commerce.settings',
        'commerce-gateways' => 'commerce.settings.gateways',
        'commerce-promotions' => 'commerce.promotions',
        'commerce-test-center' => 'commerce.settings.test-center',
        'commerce-storefront' => 'commerce.storefront.show',
        'commerce-products' => 'commerce.products',
        'commerce-reconciliation' => 'commerce.reconciliation',
        'commerce-webhooks' => 'commerce.webhooks',
        'commerce-orders' => 'commerce.orders',
        'commerce-reports' => 'commerce.reports',
        'commerce-documents-list' => 'commerce.documents',
        'commerce-subscriptions' => 'commerce.subscriptions',
        'commerce-tax' => 'commerce.settings.tax',
        'commerce-legal' => 'commerce.settings.legal',
        'commerce-documents' => 'commerce.settings.documents',
        'commerce-capacity' => 'commerce.capacity',
        'admin-applications' => 'applications',
        'admin-waitlist' => 'waitlist',
        'admin-tickets' => 'tickets',
        'admin-extensions' => 'extensions',
        'admin-wishes' => 'wishes',
        'wizard' => 'wizard',
        'wizard-bundles' => 'bundles',
        'roles' => 'roles',
        'servers' => 'servers',
        'unmanaged-users' => 'servers.unmanaged',
        'integrations' => 'integrations',
        'discord' => 'discord',
        'request-settings' => 'requests.settings',
        'request-queue' => 'requests.queue',
        'admin-statistics' => 'statistics',
        'maintenance' => 'maintenance',
        'analytics' => 'analytics',
        'analytics-live' => 'analytics.live',
        'analytics-servers' => 'analytics.servers',
        'analytics-members' => 'analytics.members',
        'analytics-requests' => 'analytics.requests',
        'analytics-automation' => 'analytics.automation',
        'alert-center' => 'alert-center',
        'reports' => 'reports',
        'club-moderation' => 'club-posts',
        'movie-nights' => 'movie-nights',
        'challenges' => 'challenges',
        'announcements' => 'announcements',
        'mail' => 'mail',
        'mail-texts' => 'mail-texts',
        'newsletters' => 'newsletters',
        'mail-log' => 'mail-log',
        'look' => 'look',
        'front-page' => 'front-page',
        'site-pages' => 'site-pages',
        'pictures' => 'pictures',
        'system' => 'system',
        'checks' => 'checks',
        'plugins' => 'plugins',
        'marketplace' => 'plugins.marketplace',
        'security' => 'security',
        'policies' => 'security.policies',
        'languages' => 'settings.languages',
        'webhooks' => 'webhooks',
        'api-keys' => 'api-keys',
        'jobs' => 'jobs',
        'workflows' => 'workflows',
        'access-automation' => 'automation',
        'alerts' => 'alerts',
        'backups' => 'backups',
        'audit' => 'audit',
        'settings' => 'settings',
        'management' => 'management',
    ];

    /** @return array<string, string> */
    public static function links(User $user): array
    {
        if (! $user->is_admin || $user->disabled_at !== null) {
            return [];
        }

        $links = [];
        $mode = app(CommerceMode::class);
        $commerce = $mode->enabled();
        // Keep configured installations manageable during the transition to the plugin.
        $setup = $mode->mode() !== CommerceMode::OFF
            || (! Plugins::safeMode() && Plugins::enabled('extension')->contains('id', 'clubarr/commerce')
                && app(Extensions::class)->lifecycleGuardFor('clubarr/commerce') !== null);
        foreach (self::ROUTES as $key => $short) {
            if (! $commerce && str_starts_with($key, 'commerce-')) {
                if (! $setup || ! in_array($key, ['commerce-settings', 'commerce-gateways'], true)) {
                    continue;
                }
            }
            if ($key === 'commerce-test-center' && ! config('clubarr.commerce_fake_gateway')) {
                continue;
            }
            $name = 'filament.admin.studio.'.$short;
            $permission = AuthorizeAdminRoute::permissionFor($name);
            $allowed = match ($permission) {
                AuthorizeAdminRoute::ANY => true,
                AuthorizeAdminRoute::FULL, null => AdminRole::full($user),
                default => AdminRole::can($user, $permission),
            };
            if ($allowed) {
                $links[$key] = route($name, [], false);
            }
        }

        return $links;
    }

    /**
     * @param  array<string, string>|null  $links
     * @return array{favorites: list<string>, closed: list<string>}
     */
    public static function preferences(User $user, ?array $links = null): array
    {
        $stored = $user->admin_navigation ?? [];

        return [
            'favorites' => array_values(array_unique(array_intersect($stored['favorites'] ?? [], array_keys($links ?? self::links($user))))),
            'closed' => array_values(array_unique(array_intersect($stored['closed'] ?? self::DEFAULT_CLOSED, self::GROUPS))),
        ];
    }
}
