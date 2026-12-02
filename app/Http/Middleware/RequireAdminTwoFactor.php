<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SiteSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireAdminTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_admin && $user->disabled_at === null, 403);
        if (app(SiteSettings::class)->get('admin_2fa_required') === '0' || $request->session()->get('clubarr.sso') === true
            || filled($user->app_authentication_secret)) {
            return $next($request);
        }

        return redirect()->guest(route('filament.admin.auth.multi-factor-authentication.set-up-required'));
    }
}
