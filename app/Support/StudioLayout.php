<?php

namespace App\Support;

use App\Filament\App\Pages\InviteFriend;
use App\Filament\App\Pages\MyDevices;
use App\Models\User;
use App\Services\Branding;
use App\Services\MemberInvites;
use App\Services\Requests as MediaRequests;
use App\Services\SiteSettings;
use App\Services\Wishes;

final class StudioLayout
{
    public static function for(User $user, string $page): array
    {
        return [
            'site' => ['name' => (string) app(SiteSettings::class)->get('site_name'), 'logo' => Branding::logoUrl(), 'version' => config('clubarr.version')],
            'viewer' => ['name' => $user->name, 'admin' => (bool) $user->is_admin],
            'current' => $page,
            'urls' => [
                'home' => route('filament.app.studio.home'),
                'overview' => $user->is_admin ? route('filament.admin.studio.overview') : null,
                'invitations' => $user->is_admin ? route('filament.admin.studio.invitations') : null,
                'members' => $user->is_admin ? route('filament.admin.studio.members') : null,
                'servers' => AdminRole::full($user) ? route('filament.admin.studio.servers') : null,
                'integrations' => AdminRole::full($user) ? route('filament.admin.studio.integrations') : null,
                'requestSettings' => AdminRole::full($user) ? route('filament.admin.studio.requests.settings') : null,
                'access' => route('filament.app.studio.access'),
                'requests' => app(MediaRequests::class)->availableFor($user) ? route('filament.app.studio.requests') : null,
                'club' => route('filament.app.studio.club'),
                'wishes' => Wishes::enabled() ? route('filament.app.studio.wishes') : null,
                'devices' => MyDevices::canAccess() ? MyDevices::getUrl(panel: 'app') : null,
                'inviteFriend' => MemberInvites::allowed($user) ? InviteFriend::getUrl(panel: 'app') : null,
                'join' => route('filament.app.join'),
                'stats' => route('filament.app.studio.stats'),
                'help' => route('filament.app.studio.help'),
                'account' => route('filament.app.auth.profile'),
                'admin' => url('/admin/management'),
                'logout' => route('filament.app.auth.logout'),
            ],
        ];
    }
}
