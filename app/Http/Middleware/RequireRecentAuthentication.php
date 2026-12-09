<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive actions need a password or 2FA confirmation within the last ten minutes
 * (architecture §7.3, C8). Enforced here on the server; the page only asks early.
 */
final class RequireRecentAuthentication
{
    public const SESSION_KEY = 'clubarr.reauthenticated_at';

    public const WINDOW_SECONDS = 600;

    public static function fresh(Request $request): bool
    {
        $at = (int) $request->session()->get(self::SESSION_KEY, 0);

        return $at > 0 && now()->getTimestamp() - $at < self::WINDOW_SECONDS;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::fresh($request)) {
            return response()->json(['reauthenticate' => true, 'message' => __('Confirm it is you to continue.')], 423);
        }

        return $next($request);
    }
}
