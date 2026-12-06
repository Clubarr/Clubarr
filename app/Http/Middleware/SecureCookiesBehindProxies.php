<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cookies and reverse proxies, before the session starts:
 *
 * - Without SESSION_SECURE_COOKIE set, the session and XSRF cookies are
 *   marked Secure for each request that came over https (directly, or
 *   through a proxy in TRUSTED_PROXIES), and not for plain http. So https
 *   visitors get Secure cookies while opening Clubarr on its LAN address
 *   over http (common on Unraid) keeps working. A value that is set wins.
 * - A request with X-Forwarded-* headers from an address that is not a
 *   trusted proxy means a proxy Clubarr ignores: every visitor then looks
 *   like the proxy (one rate limit for all) and https looks like http. It
 *   is noted (hourly at most) and shown under Checks (see Checks).
 */
final class SecureCookiesBehindProxies
{
    public const UNTRUSTED = 'clubarr:proxy-untrusted';

    public function handle(Request $request, Closure $next): Response
    {
        $configured = config('session.secure');
        if ($configured === null || $configured === '') {
            config(['session.secure' => $request->isSecure()]);
        }

        if (($request->headers->has('X-Forwarded-For') || $request->headers->has('X-Forwarded-Proto')) && ! $request->isFromTrustedProxy()) {
            $seen = Cache::get(self::UNTRUSTED);
            if (! is_array($seen) || ($seen['at'] ?? 0) < now()->subHour()->getTimestamp()) {
                Cache::put(self::UNTRUSTED, ['ip' => (string) $request->server('REMOTE_ADDR'), 'at' => now()->getTimestamp()], now()->addDay());
            }
        }

        return $next($request);
    }
}
