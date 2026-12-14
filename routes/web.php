<?php

use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Http\Controllers\VisualEffectsController;
use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Models\SiteImage;
use App\Services\Branding;
use App\Services\Landing;
use App\Services\SiteImages;
use App\Services\SiteSettings;
use App\Services\Theme;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Only sanitized visual configuration; never return plugin settings or credentials.
Route::get('/visual-effects/{surface}', VisualEffectsController::class)
    ->whereIn('surface', ['public', 'member', 'admin'])
    ->middleware(['auth.session', 'throttle:30,1,visual-effects'])
    ->name('visual-effects');

require __DIR__.'/public-access.php';
require __DIR__.'/member.php';
require __DIR__.'/admin.php';

// The web app manifest: Clubarr on the home screen, with the site's name, colour and logo.
Route::get('/manifest.webmanifest', function () {
    $name = (string) app(SiteSettings::class)->get('site_name');
    $logo = Branding::logo();
    $icons = $logo !== null && in_array($logo['type'], ['image/png', 'image/webp'], true)
        ? [['src' => Branding::logoUrl(), 'sizes' => 'any', 'type' => $logo['type'], 'purpose' => 'any']]
        : [];
    $own = SiteImage::urlFor((string) app(SiteSettings::class)->get('app_icon'));
    if ($own !== null) {
        $icons = [['src' => $own, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable']];
    }
    $icons[] = ['src' => asset('clubarr-icon.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'];
    $icons[] = ['src' => asset('clubarr-icon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'];

    return response()->json([
        'name' => $name, 'short_name' => mb_substr($name, 0, 12), 'start_url' => '/', 'scope' => '/', 'display' => 'standalone',
        'background_color' => Theme::current() === 'midnight' ? '#0f172a' : '#07070a', 'theme_color' => Theme::accentHex(), 'icons' => $icons,
    ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
})->name('manifest');

// The public status page, when it is on (Settings → Members): servers, uptime, planned maintenance.
Route::get('/status', function () {
    abort_unless(app(SiteSettings::class)->get('status_page') === '1', 404);
    $upcoming = Maintenance::upcoming();
    $servers = MediaServer::where('is_enabled', true)->orderBy('name')->get()->map(fn (MediaServer $s) => [
        'name' => $s->name,
        'state' => $upcoming->contains(fn (Maintenance $m) => $m->isNow() && ($m->media_server_id === null || $m->media_server_id === $s->id)) ? 'maintenance' : ($s->last_error === null ? 'up' : 'down'),
        'day' => ServerCheck::uptime($s, 1), 'month' => ServerCheck::uptime($s, 30),
    ])->all();

    return response()->view('status', ['site' => (string) app(SiteSettings::class)->get('site_name'), 'color' => Theme::accentHex(), 'font' => Theme::font(),
        'theme' => Theme::current(), 'servers' => $servers, 'maintenance' => $upcoming->reject(fn (Maintenance $m) => $m->isNow())->map(fn (Maintenance $m) => $m->describe())->values()->all()]);
})->name('status');

// Leaving the newsletter: a signed link, no sign-in; mail programs post to it for one-click unsubscribe (no CSRF token there).
Route::match(['get', 'post'], '/newsletter/leave/{user}', NewsletterUnsubscribeController::class)
    ->middleware(['signed:relative', 'throttle:20,1'])->withoutMiddleware(ValidateCsrfToken::class)->whereNumber('user')->name('newsletter.unsubscribe');

// The admin's pictures (backgrounds, front page, app icon): public, like the logo.
Route::get('/site-images/{key}', function (string $key) {
    $image = SiteImages::get($key);
    abort_if($image === null, 404);

    return response($image['body'], 200, ['Content-Type' => $image['type'], 'Cache-Control' => 'public, max-age=2592000, immutable', 'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'"]);
})->where('key', '[A-Za-z0-9]{24}')->name('site-image');

// The admin's own pages (Site → Pages), when published.
Route::get('/p/{slug}', fn (string $slug) => app(Landing::class)->page($slug))->where('slug', '[a-z0-9-]{1,60}')->name('site-page');
