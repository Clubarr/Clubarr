<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SiteSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplySiteLocale
{
    /** The languages with a lang/<code>.json (English is the source). Adding one here and its file adds a language. */
    public const LOCALES = ['en' => 'English', 'da' => 'Dansk'];

    public function handle(Request $request, Closure $next): Response
    {
        // A member's own language applies to their pages; the admin area stays in the site's
        // language, so texts staff write or send to members are not in one admin's language.
        $user = $request->user();
        $own = $user instanceof User && ! $request->routeIs('filament.admin.*') ? $user->ownLocale() : null;
        $locale = $own ?? app(SiteSettings::class)->get('locale');
        if (isset(self::LOCALES[$locale])) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
