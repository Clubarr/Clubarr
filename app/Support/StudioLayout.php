<?php

namespace App\Support;

use App\Analytics\MemberLiveSessions;
use App\Commerce\Checkout\StoreAvailability;
use App\Commerce\CommerceMode;
use App\Http\Controllers\MemberBillingController;
use App\Models\User;
use App\Plugins\Sdk\Extensions;
use App\Services\Branding;
use App\Services\MemberInvites;
use App\Services\NavigationBadges;
use App\Services\SiteSettings;
use App\Services\Watching;
use App\Services\Wishes;

final class StudioLayout
{
    public static function for(User $user, string $page): array
    {
        $staff = $user->is_admin && request()->routeIs('filament.admin.*');

        return [
            'site' => ['name' => (string) app(SiteSettings::class)->get('site_name'), 'logo' => Branding::logoUrl(), 'version' => config('clubarr.version'),
                'portal' => ['discovery' => app(SiteSettings::class)->get('portal_home_discovery') !== '0', 'statistics' => app(SiteSettings::class)->get('portal_statistics') !== '0', 'library' => app(SiteSettings::class)->get('portal_library_link') !== '0',
                    'communityWishes' => app(SiteSettings::class)->get('portal_community_wishes') !== '0', 'communityEvents' => app(SiteSettings::class)->get('portal_community_events') !== '0', 'communityNews' => app(SiteSettings::class)->get('portal_community_news') !== '0']],
            'viewer' => ['name' => $user->name, 'admin' => (bool) $user->is_admin, 'role' => $staff ? AdminRole::label($user) : null,
                'permissions' => $staff ? AdminRole::permissions($user) : [], 'full' => $staff && AdminRole::full($user)],
            'current' => $page,
            // Links plugins add (SDK navigation), for this area and this viewer's permissions.
            'pluginNavigation' => array_values(array_map(fn (array $n) => ['key' => $n['key'], 'label' => $n['label'], 'url' => $n['url']],
                array_filter(app(Extensions::class)->navigationFor($staff ? 'admin' : 'member'),
                    fn (array $n) => $n['permission'] === null || ($staff ? AdminRole::can($user, $n['permission']) : false)))),
            'navigationBadges' => fn () => app(NavigationBadges::class)->for($user, $staff),
            'urls' => [
                'navigationUpdates' => route($staff ? 'filament.admin.studio.navigation' : 'filament.app.studio.navigation'),
                'home' => route('filament.app.studio.home'),
                'overview' => $user->is_admin ? route('filament.admin.studio.overview') : null,
                'invitations' => AdminRole::can($user, Permission::INVITATIONS) ? route('filament.admin.studio.invitations') : null,
                'members' => AdminRole::can($user, Permission::MEMBERS_VIEW) ? route('filament.admin.studio.members') : null,
                'adminTickets' => AdminRole::can($user, Permission::SUPPORT) ? route('filament.admin.studio.tickets') : null,
                'adminExtensions' => $user->is_admin ? route('filament.admin.studio.extensions') : null,
                'adminWishes' => $user->is_admin ? route('filament.admin.studio.wishes') : null,
                'adminReports' => $user->is_admin ? route('filament.admin.studio.club-posts', ['filter' => 'reported']) : null,
                'adminApplications' => AdminRole::can($user, Permission::ADMISSIONS) ? route('filament.admin.studio.applications') : null,
                'adminWaitlist' => $user->is_admin ? route('filament.admin.studio.waitlist') : null,
                'servers' => AdminRole::can($user, Permission::SERVERS) ? route('filament.admin.studio.servers') : null,
                'unmanagedUsers' => AdminRole::can($user, Permission::SERVERS) ? route('filament.admin.studio.servers.unmanaged') : null,
                'integrations' => AdminRole::can($user, Permission::INTEGRATIONS) ? route('filament.admin.studio.integrations') : null,
                'audit' => AdminRole::can($user, Permission::AUDIT) ? route('filament.admin.studio.audit') : null,
                'requestSettings' => AdminRole::can($user, Permission::INTEGRATIONS) ? route('filament.admin.studio.requests.settings') : null,
                'requestQueue' => $staff && AdminRole::can($user, Permission::REQUESTS) ? route('filament.admin.studio.requests.queue') : null,
                'system' => $staff && AdminRole::can($user, Permission::SYSTEM) ? route('filament.admin.studio.system') : null,
                'jobs' => $staff && AdminRole::can($user, Permission::SYSTEM) ? route('filament.admin.studio.jobs') : null,
                'workflows' => $staff && AdminRole::can($user, Permission::AUTOMATION) ? route('filament.admin.studio.workflows') : null,
                'analytics' => $staff && AdminRole::can($user, Permission::STATISTICS) ? route('filament.admin.studio.analytics') : null,
                'live' => $staff && AdminRole::can($user, Permission::STATISTICS_LIVE) ? route('filament.admin.studio.analytics.live') : null,
                'analyticsServers' => $staff && AdminRole::can($user, Permission::SYSTEM) ? route('filament.admin.studio.analytics.servers') : null,
                'alertCenter' => $staff && AdminRole::can($user, Permission::SYSTEM) ? route('filament.admin.studio.alert-center') : null,
                'reports' => $staff && AdminRole::can($user, Permission::STATISTICS) ? route('filament.admin.studio.reports') : null,
                'plugins' => $staff && AdminRole::can($user, Permission::PLUGINS) ? route('filament.admin.studio.plugins') : null,
                'languages' => $staff && AdminRole::can($user, Permission::SETTINGS) ? route('filament.admin.studio.settings.languages') : null,
                'webhooks' => $staff && AdminRole::full($user) ? route('filament.admin.studio.webhooks') : null,
                'security' => $staff && AdminRole::can($user, Permission::SECURITY) ? route('filament.admin.studio.security') : null,
                'mySecurity' => ! $staff ? route('filament.app.studio.security') : null,
                'apiKeys' => $staff && AdminRole::full($user) ? route('filament.admin.studio.api-keys') : null,
                'backups' => $staff && AdminRole::can($user, Permission::BACKUPS_VIEW) ? route('filament.admin.studio.backups') : null,
                'roles' => $staff && AdminRole::can($user, Permission::ADMINS) ? route('filament.admin.studio.roles') : null,
                'settings' => $staff && AdminRole::can($user, Permission::SETTINGS) ? route('filament.admin.studio.settings') : null,
                'adminSearch' => $staff ? route('filament.admin.studio.search') : null,
                'find' => route('filament.app.studio.find'),
                'access' => route('filament.app.studio.access'),
                'billing' => MemberBillingController::visible($user) ? route('filament.app.studio.billing') : null,
                'store' => app(CommerceMode::class)->purchasesAllowed() && app(StoreAvailability::class)->open() ? route('filament.app.store.index') : null,
                'start' => route('filament.app.studio.start'),
                'requests' => route('filament.app.studio.requests'),
                'adminStatistics' => AdminRole::can($user, Permission::STATISTICS) ? route('filament.admin.studio.statistics') : null,
                'club' => route('filament.app.studio.club'),
                'wishes' => Wishes::enabled() ? route('filament.app.studio.wishes') : null,
                'devices' => (app(Watching::class)->enabled() || (! $staff && app(MemberLiveSessions::class)->available($user))) ? route('filament.app.studio.devices') : null,
                'inviteFriend' => MemberInvites::allowed($user) ? route('filament.app.studio.invite') : null,
                'join' => route('filament.app.join'),
                'stats' => route('filament.app.studio.stats'),
                'help' => route('filament.app.studio.help'),
                'account' => route('filament.app.auth.profile'),
                'locale' => route('filament.app.profile.locale'),
                'admin' => $user->is_admin ? route('filament.admin.studio.management') : null,
                'logout' => route('filament.app.auth.logout'),
            ],
        ];
    }
}
