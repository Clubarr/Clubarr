<?php

namespace App\Http\Middleware;

use App\Services\Branding;
use App\Services\SiteSettings;
use Closure;
use Illuminate\Http\Request;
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
        return [
            ...parent::share($request),
            'branding' => fn () => ['name' => (string) app(SiteSettings::class)->get('site_name'), 'logo' => Branding::logoUrl()],
            'csrfToken' => $request->session()->token(),
        ];
    }
}
