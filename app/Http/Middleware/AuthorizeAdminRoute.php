<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AdminRole;
use App\Support\Permission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\RedirectController;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * One permission for every admin route, by route name (after
 * "filament.admin.studio."). A route that is not in the map is for full
 * admins only, so a new route is closed until it is given a permission
 * (AdminRoutePermissionsTest fails for it). Controllers check the finer
 * cases (another admin's account, a role one may give) themselves.
 */
final class AuthorizeAdminRoute
{
    /** Open to every staff member. */
    public const ANY = '*';

    /** Full admins only, on purpose (API keys act with an admin's full rights; roles decide who may do what). */
    public const FULL = '!';

    /** @var array<string, string> exact names first; "prefix.*" covers prefix and everything under it */
    public const MAP = [
        'overview' => self::ANY,
        'dashboard.preferences' => self::ANY,
        'navigation' => self::ANY,
        'navigation.preferences' => self::ANY,
        // The plugin page dispatcher checks the specific registered permission.
        'plugin-pages' => self::ANY,
        'plugin-page-actions' => self::ANY,
        'management' => self::ANY,
        'search' => self::ANY,

        'reauthenticate' => self::ANY,
        'commerce.settings' => Permission::COMMERCE_GATEWAYS,
        'commerce.settings.*' => Permission::COMMERCE_GATEWAYS,
        'commerce.products' => Permission::COMMERCE_VIEW,
        'commerce.promotions' => Permission::COMMERCE_VIEW,
        'commerce.promotions.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.orders' => Permission::COMMERCE_VIEW,
        'commerce.documents' => Permission::COMMERCE_VIEW,
        'commerce.reports' => Permission::COMMERCE_REPORTS,
        'commerce.reports.export' => Permission::COMMERCE_EXPORT,
        'commerce.documents.show' => Permission::COMMERCE_VIEW,
        'commerce.documents.pdf' => Permission::COMMERCE_VIEW,
        'commerce.documents.credit-note' => Permission::COMMERCE_VIEW,
        'commerce.documents.legal-hold' => Permission::COMMERCE_LEGAL_HOLD,
        'commerce.subscriptions' => Permission::COMMERCE_VIEW,
        'commerce.subscriptions.show' => Permission::COMMERCE_VIEW,
        'commerce.subscriptions.*' => Permission::COMMERCE_SUBSCRIPTIONS,
        'commerce.orders.billing' => Permission::COMMERCE_SENSITIVE,
        'commerce.orders.refund' => Permission::COMMERCE_REFUNDS,
        'commerce.capacity' => Permission::COMMERCE_CAPACITY,
        'commerce.capacity.*' => Permission::COMMERCE_CAPACITY,
        'commerce.products.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.product-lines.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.prices.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.storefront' => Permission::COMMERCE_CATALOGUE,
        'commerce.reconciliation' => Permission::COMMERCE_VIEW,
        'commerce.webhooks' => Permission::COMMERCE_GATEWAYS,
        'commerce.webhooks.*' => Permission::COMMERCE_GATEWAYS,
        'commerce.reconciliation.*' => Permission::COMMERCE_REFUNDS,
        'commerce.storefront.show' => Permission::COMMERCE_VIEW,
        'commerce.gateways.*' => Permission::COMMERCE_GATEWAYS,
        'members' => Permission::MEMBERS_VIEW,
        'members.detail' => Permission::MEMBERS_VIEW,
        'members.legacy' => Permission::MEMBERS_VIEW,
        'members.legacy-edit' => Permission::MEMBERS_VIEW,
        'members.remote-users' => Permission::MEMBERS_MANAGE,
        'members.export' => Permission::MEMBERS_EXPORT,
        'members.new' => Permission::MEMBERS_CREATE,
        'members.new.remote-users' => Permission::MEMBERS_CREATE,
        'members.store' => Permission::MEMBERS_CREATE,
        'members.legacy-create' => Permission::MEMBERS_CREATE,
        'members.*' => Permission::MEMBERS_MANAGE,
        'groups.*' => Permission::MEMBERS_GROUPS,
        'roles' => Permission::ADMINS,
        'roles.*' => self::FULL,

        'invitations.*' => Permission::INVITATIONS,
        'applications.*' => Permission::ADMISSIONS,
        'waitlist.*' => Permission::ADMISSIONS,

        'tickets.*' => Permission::SUPPORT,
        'extensions.*' => Permission::SUPPORT,
        'wishes.*' => Permission::SUPPORT,
        'club-posts.*' => Permission::COMMUNITY,
        'movie-nights.*' => Permission::COMMUNITY,
        'challenges.*' => Permission::COMMUNITY,
        'announcements.*' => Permission::COMMUNITY,
        'statistics.live' => Permission::STATISTICS_LIVE,
        'analytics.live' => Permission::STATISTICS_LIVE,
        'analytics.live.data' => Permission::STATISTICS_LIVE,
        'analytics.live.summary' => Permission::STATISTICS_LIVE,
        'analytics.servers' => Permission::SYSTEM,
        'analytics.servers.clear-changes' => self::FULL,
        'analytics.members.show' => Permission::MEMBERS_VIEW,
        'analytics.members.forget' => Permission::MEMBERS_MANAGE,
        'analytics.automation' => Permission::AUTOMATION,
        'analytics' => Permission::STATISTICS,
        'analytics.*' => Permission::STATISTICS,
        'alert-center.rules' => Permission::SETTINGS,
        'alert-center' => Permission::SYSTEM,
        'alert-center.*' => Permission::SYSTEM,
        'plugins' => Permission::PLUGINS,
        'plugins.*' => Permission::PLUGINS,
        'reports.schedule' => Permission::SETTINGS,
        'reports' => Permission::STATISTICS,
        'reports.*' => Permission::STATISTICS,
        'statistics' => Permission::STATISTICS,

        'servers.*' => Permission::SERVERS,
        'maintenance.*' => Permission::SERVERS,
        'requests.queue.*' => Permission::REQUESTS,
        'requests.*' => Permission::INTEGRATIONS,
        'integrations.webhook-save' => self::FULL,
        'integrations.*' => Permission::INTEGRATIONS,
        'discord.*' => Permission::INTEGRATIONS,
        '@pages.integrations' => Permission::INTEGRATIONS,

        'health' => Permission::SYSTEM,
        'system' => Permission::SYSTEM,
        'system.forget-integration' => self::FULL,
        'checks' => Permission::SYSTEM,
        'jobs.retry' => Permission::JOBS,
        'jobs.retry-all' => Permission::JOBS,
        'jobs.forget' => Permission::JOBS,
        'jobs.*' => Permission::SYSTEM,
        'backups.verify' => Permission::BACKUPS_VIEW,
        'backups.preview' => Permission::BACKUPS_MANAGE,
        'backups' => Permission::BACKUPS_VIEW,
        'backups.*' => Permission::BACKUPS_MANAGE,
        'backup.*' => Permission::BACKUPS_MANAGE,
        'audit.export' => Permission::AUDIT_EXPORT,
        'audit' => Permission::AUDIT,

        'settings.*' => Permission::SETTINGS,
        'automation.*' => Permission::SETTINGS,
        'workflows' => Permission::AUTOMATION,
        'workflows.*' => Permission::AUTOMATION,
        'alerts.*' => Permission::SETTINGS,
        'wizard.*' => Permission::SETTINGS,
        'bundles.*' => Permission::SETTINGS,
        'mail.*' => Permission::MAIL,
        'mail-texts.*' => Permission::MAIL,
        'mail-log.*' => Permission::MAIL,
        'newsletters.*' => Permission::MAIL,
        'front-page.*' => Permission::WEBSITE,
        'look.*' => Permission::WEBSITE,
        'site-pages.*' => Permission::WEBSITE,
        'pictures.*' => Permission::WEBSITE,
        'api-keys.*' => self::FULL,
        'security' => Permission::SECURITY,
        'security.*' => Permission::SECURITY,
        'webhooks' => self::FULL,
        'webhooks.*' => self::FULL,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $route = $request->route();
        // Old addresses that only redirect to a new one: the new one is checked.
        if ($route !== null && self::redirects($route)) {
            return $next($request);
        }
        $permission = self::permissionFor((string) $route?->getName());
        abort_unless(match ($permission) {
            self::ANY => $user->is_admin,
            self::FULL, null => AdminRole::full($user),
            default => AdminRole::can($user, $permission),
        }, 403);

        return $next($request);
    }

    public static function redirects(Route $route): bool
    {
        return ltrim($route->getActionName(), '\\') === RedirectController::class;
    }

    /** The permission a route needs; null when it is in no map (full admins only). */
    public static function permissionFor(string $name): ?string
    {
        if (str_starts_with($name, 'filament.admin.studio.')) {
            $short = substr($name, strlen('filament.admin.studio.'));
        } elseif (str_starts_with($name, 'filament.admin.') && $name !== 'filament.admin.') {
            $short = '@'.substr($name, strlen('filament.admin.'));
        } else {
            return null;
        }
        if (isset(self::MAP[$short])) {
            return self::MAP[$short];
        }
        foreach (self::MAP as $pattern => $permission) {
            if (str_ends_with($pattern, '.*') && ($short === substr($pattern, 0, -2) || str_starts_with($short, substr($pattern, 0, -1)))) {
                return $permission;
            }
        }

        return null;
    }
}
