<?php

namespace App\Support;

use App\Models\User;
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
            'site' => ['name' => (string) app(SiteSettings::class)->get('site_name'), 'logo' => Branding::logoUrl(), 'version' => config('clubarr.version')],
            'viewer' => ['name' => $user->name, 'admin' => (bool) $user->is_admin],
            'current' => $page,
            'navigationBadges' => fn () => app(NavigationBadges::class)->for($user, $staff),
            'urls' => [
                'navigationUpdates' => route($staff ? 'filament.admin.studio.navigation' : 'filament.app.studio.navigation'),
                'home' => route('filament.app.studio.home'),
                'overview' => $user->is_admin ? route('filament.admin.studio.overview') : null,
                'invitations' => $user->is_admin ? route('filament.admin.studio.invitations') : null,
                'members' => $user->is_admin ? route('filament.admin.studio.members') : null,
                'adminTickets' => $user->is_admin ? route('filament.admin.studio.tickets') : null,
                'adminExtensions' => $user->is_admin ? route('filament.admin.studio.extensions') : null,
                'adminWishes' => $user->is_admin ? route('filament.admin.studio.wishes') : null,
                'adminReports' => $user->is_admin ? route('filament.admin.studio.club-posts', ['filter' => 'reported']) : null,
                'adminApplications' => $user->is_admin ? route('filament.admin.studio.applications') : null,
                'adminWaitlist' => $user->is_admin ? route('filament.admin.studio.waitlist') : null,
                'servers' => AdminRole::can($user, Permission::SERVERS) ? route('filament.admin.studio.servers') : null,
                'integrations' => AdminRole::can($user, Permission::INTEGRATIONS) ? route('filament.admin.studio.integrations') : null,
                'audit' => AdminRole::can($user, Permission::AUDIT) ? route('filament.admin.studio.audit') : null,
                'requestSettings' => AdminRole::can($user, Permission::INTEGRATIONS) ? route('filament.admin.studio.requests.settings') : null,
                'find' => route('filament.app.studio.find'),
                'access' => route('filament.app.studio.access'),
                'requests' => route('filament.app.studio.requests'),
                'adminStatistics' => $user->is_admin ? route('filament.admin.studio.statistics') : null,
                'club' => route('filament.app.studio.club'),
                'wishes' => Wishes::enabled() ? route('filament.app.studio.wishes') : null,
                'devices' => app(Watching::class)->enabled() ? route('filament.app.studio.devices') : null,
                'inviteFriend' => MemberInvites::allowed($user) ? route('filament.app.studio.invite') : null,
                'join' => route('filament.app.join'),
                'stats' => route('filament.app.studio.stats'),
                'help' => route('filament.app.studio.help'),
                'account' => route('filament.app.auth.profile'),
                'admin' => $user->is_admin ? route('filament.admin.studio.management') : null,
                'logout' => route('filament.app.auth.logout'),
            ],
        ];
    }
}
