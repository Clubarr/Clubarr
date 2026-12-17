<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Plugins\Plugins;
use App\Services\Branding;
use App\Services\SiteSettings;
use App\Services\Theme;
use App\Services\VisualEffects;
use App\Support\AdminNavigation;
use App\Support\Languages;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'inertia';

    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function share(Request $request): array
    {
        $locale = app()->getLocale();
        $surface = $request->routeIs('filament.admin.studio.*') ? 'admin' : ($request->routeIs('filament.*.auth.*', 'filament.app.join', 'filament.app.apply', 'filament.app.waitlist*', 'filament.app.claim', 'filament.app.setup', 'filament.app.ticket.guest') ? 'public' : 'member');

        return [
            ...parent::share($request),
            'branding' => fn () => ['name' => (string) app(SiteSettings::class)->get('site_name'), 'logo' => Branding::logoUrl()],
            // Controllers answer many actions with ->with('success'); Notice shows it.
            'successMessage' => fn () => $request->session()->get('success'),
            'csrfToken' => $request->session()->token(),
            'locale' => $locale,
            'adminNavigation' => Inertia::always(function () use ($request): ?array {
                $user = $request->user();
                if (! $request->routeIs('filament.admin.studio.*') || ! $user instanceof User || ! $user->is_admin || $user->disabled_at !== null) {
                    return null;
                }

                $links = AdminNavigation::links($user);

                return AdminNavigation::preferences($user, $links) + ['links' => $links,
                    'saveUrl' => route('filament.admin.studio.navigation.preferences', [], false)];
            }),
            'themePreferences' => Inertia::always(function () use ($request): ?array {
                $user = $request->user();
                if (! $user instanceof User || $user->disabled_at !== null) {
                    return null;
                }

                return ['member' => $user->themePreference('member'), 'admin' => $user->themePreference('admin'),
                    'visualEffects' => $user->visual_effects,
                    'saveUrl' => route('filament.app.profile.theme', [], false)];
            }),
            'themeEngine' => fn () => ['member' => Theme::engine('member'), 'public' => Theme::engine('public')],
            'themeAtmosphere' => fn () => ['member' => Theme::atmosphere('member'), 'public' => Theme::atmosphere('public')],
            'themeMotionEnabled' => fn () => Theme::motionAllowed(),
            'visualEffects' => Inertia::always(fn () => VisualEffects::forSurface($surface)),
            'visualEffectsUrl' => Inertia::always(fn () => route('visual-effects', ['surface' => $surface], false)),
            'locales' => Languages::options(),
            // The language's lines for t() in the Vue pages: sent once per language and release,
            // then kept by the browser across visits (an Inertia "once" prop).
            // Keyed by language, release and installed packs: a pack update reaches browsers without a Clubarr update.
            'translations' => Inertia::once(fn () => Languages::lines($locale))
                ->as('translations-'.$locale.'-'.substr(md5((string) config('clubarr.version').'|'.Plugins::enabled('language')->map(fn ($p) => $p->id.$p->version)->implode(',')), 0, 8)),
        ];
    }
}
