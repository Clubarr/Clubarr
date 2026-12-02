<?php

namespace App\Support;

use App\Filament\App\Pages\MyAccess;
use App\Models\User;
use App\Services\Branding;
use App\Services\Requests as MediaRequests;
use App\Services\SiteSettings;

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
                'access' => MyAccess::getUrl(panel: 'app'),
                'requests' => app(MediaRequests::class)->availableFor($user) ? route('filament.app.studio.requests') : null,
                'stats' => route('filament.app.studio.stats'),
                'help' => route('filament.app.pages.help'),
                'account' => route('filament.app.auth.profile'),
                'admin' => url('/admin/management'),
                'logout' => route('filament.app.auth.logout'),
            ],
        ];
    }
}
