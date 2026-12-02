<?php

namespace App\Providers\Filament;

use App\Http\Controllers\StudioController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireAdminTwoFactor;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Support\Facades\Route;

/**
 * /admin: only for admins. Two-factor sign-in is required (set up on the
 * first sign-in) unless turned off under Settings → Security; see
 * RequireAdminTwoFactor.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelDefaults::apply($panel)
            ->id('admin')
            ->path('admin')
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireAdminTwoFactor::class)
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
            ->pages([Dashboard::class])
            ->navigationItems([
                NavigationItem::make('studio-overview')->label(fn () => __('Overview'))->icon('heroicon-o-squares-2x2')
                    ->sort(-10)->url(fn () => route('filament.admin.studio.overview')),
            ])
            ->authenticatedRoutes(function () {
                Route::middleware([RequireAdminTwoFactor::class, HandleInertiaRequests::class])->group(function () {
                    Route::get('/overview', [StudioController::class, 'overview'])->name('studio.overview');
                    Route::get('/overview/members', [StudioController::class, 'members'])->name('studio.members');
                    Route::get('/overview/servers', [StudioController::class, 'servers'])->name('studio.servers');
                    Route::get('/overview/invitations', [StudioController::class, 'invitations'])->name('studio.invitations');
                    Route::post('/overview/invitations', [StudioController::class, 'storeInvitation'])->middleware('throttle:30,1')->name('studio.invitations.store');
                    Route::middleware('throttle:30,1')->group(function () {
                        Route::post('/overview/invitations/{invitation}/link', [StudioController::class, 'showInvitationLink'])->name('studio.invitations.link');
                        Route::post('/overview/invitations/{invitation}/rotate', [StudioController::class, 'rotateInvitation'])->name('studio.invitations.rotate');
                        Route::post('/overview/invitations/{invitation}/withdraw', [StudioController::class, 'withdrawInvitation'])->name('studio.invitations.withdraw');
                    });
                });
            })
            ->userMenuItems([
                'members' => Action::make('members')->label(fn () => __('My access'))->icon('heroicon-o-play-circle')->url(fn () => url('/')),
            ])
            ->databaseNotifications(false);
    }
}
