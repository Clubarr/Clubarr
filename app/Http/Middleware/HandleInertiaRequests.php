<?php

namespace App\Http\Middleware;

use App\Services\Branding;
use App\Services\SiteSettings;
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

        return [
            ...parent::share($request),
            'branding' => fn () => ['name' => (string) app(SiteSettings::class)->get('site_name'), 'logo' => Branding::logoUrl()],
            'csrfToken' => $request->session()->token(),
            'locale' => $locale,
            'locales' => ApplySiteLocale::LOCALES,
            // The language's lines for t() in the Vue pages: sent once per language and release,
            // then kept by the browser across visits (an Inertia "once" prop).
            'translations' => Inertia::once(fn () => self::lines($locale))
                ->as('translations-'.$locale.'-'.substr(md5((string) config('clubarr.version')), 0, 8)),
        ];
    }

    /** @return array<string, string> */
    private static function lines(string $locale): array
    {
        $file = lang_path($locale.'.json');
        if ($locale === 'en' || ! is_file($file)) {
            return [];
        }
        $lines = json_decode((string) file_get_contents($file), true);

        return is_array($lines) ? $lines : [];
    }
}
