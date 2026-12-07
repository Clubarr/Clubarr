<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Languages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplySiteLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        // A member's own language applies to their pages; the admin area stays in the site's
        // language, so texts staff write or send to members are not in one admin's language.
        $user = $request->user();
        $own = $user instanceof User && ! $request->routeIs('filament.admin.*') ? $user->ownLocale() : null;
        app()->setLocale($own ?? Languages::site());

        return $next($request);
    }
}
