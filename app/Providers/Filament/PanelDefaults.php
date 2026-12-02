<?php

namespace App\Providers\Filament;

use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\SignInController;
use App\Http\Middleware\ApplySiteLocale;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Backdrop;
use App\Services\Branding;
use App\Services\SiteSettings;
use App\Services\Theme;
use App\Support\InitialsAvatar;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** What the admin panel and the members' panel have in common. */
final class PanelDefaults
{
    public static function apply(Panel $panel): Panel
    {
        return $panel
            ->brandName(fn () => app(SiteSettings::class)->get('site_name'))
            ->colors(fn () => Branding::colors())
            ->brandLogo(fn () => Branding::logoUrl())
            ->brandLogoHeight('2.25rem')
            ->darkMode(true, fn () => Theme::forcesDark())
            ->font(fn () => Theme::font())
            ->favicon(fn () => Theme::iconUrl())
            // Behind sign-in, invitation and other simple pages: the admin's background, or the theme's (Streaming: posters).
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn () => Backdrop::forSimplePage())
            // Clubarr's base (tokens and shared pieces, every theme), then the theme's own, after Filament's (see Theme).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString('<link rel="stylesheet" href="'.e(Theme::baseStylesheet()).'">'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => Theme::tokens())
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => ($sheet = Theme::stylesheet()) !== null
                ? new HtmlString('<link rel="stylesheet" href="'.e($sheet).'">') : '')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<script src="'.e(asset('js/qrcode.js')).'?v='.e((string) config('clubarr.version')).'" defer></script>'
                .'<script src="'.e(asset('js/clubarr-share.js')).'?v='.e((string) config('clubarr.version')).'" defer></script>'
                // On the home screen as an app (manifest + a service worker that keeps nothing).
                .'<link rel="manifest" href="'.e(route('manifest')).'"><meta name="theme-color" content="'.e(Theme::accentHex()).'">'
                .'<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">'
                .'<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><link rel="apple-touch-icon" href="'.e(Theme::iconUrl(true)).'">'
                .'<script>if ("serviceWorker" in navigator) { addEventListener("load", () => navigator.serviceWorker.register("/sw.js").catch(() => {})) }</script>'
                // Animations off (Site → Look): one class on <html>, set before anything is drawn.
                .(app(SiteSettings::class)->get('animations') === '0' ? '<script>document.documentElement.classList.add("cb-no-motion")</script>' : '')))
            // The admin's own CSS, last, so it wins (Look → Own CSS).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => Theme::customCss())
            // The version, for those signed in (so you can see an update arrived); not shown to visitors.
            ->renderHook(PanelsRenderHook::FOOTER, fn () => auth()->check()
                ? new HtmlString('<div style="text-align:center;font-size:.75rem;opacity:.5;padding:1rem 0">Clubarr '.e((string) config('clubarr.version')).'</div>') : '')
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->login([SignInController::class, 'show'])
            ->routes(function () {
                Route::middleware(HandleInertiaRequests::class)->group(function () {
                    Route::name('auth.password-reset.')->prefix('password-reset')->group(function () {
                        Route::get('/request', [PasswordResetController::class, 'show'])->name('request');
                        Route::post('/request', [PasswordResetController::class, 'send'])->middleware('throttle:2,1,password-reset-request');
                        Route::get('/reset', [PasswordResetController::class, 'edit'])->middleware('signed')->name('reset');
                        Route::post('/reset', [PasswordResetController::class, 'update'])->middleware(['signed', 'throttle:5,1,password-reset-update']);
                    });
                    Route::post('/login', [SignInController::class, 'store'])->middleware('throttle:5,1,clubarr-login');
                    Route::post('/login/verify', [SignInController::class, 'verify'])->middleware('throttle:20,1,clubarr-login-verify');
                    Route::post('/login/cancel', [SignInController::class, 'cancel'])->middleware('throttle:20,1,clubarr-login-cancel');
                });
            })
            ->spa(false)
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                ApplySiteLocale::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
