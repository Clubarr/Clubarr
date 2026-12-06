<?php

use App\Http\Middleware\RequireSetup;
use App\Http\Middleware\SecureCookiesBehindProxies;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ShowLandingPage;
use App\Services\SiteSettings;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request) => route($request->is('admin', 'admin/*') ? 'filament.admin.auth.login' : 'filament.app.auth.login'));
        $middleware->append([SecurityHeaders::class, RequireSetup::class]);
        // Secure cookies for https requests, and noticing an untrusted proxy: before the session starts.
        $middleware->prepend(SecureCookiesBehindProxies::class);
        // The front page is for visitors: it must run after the session starts, before sign-in is required.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ShowLandingPage::class);
        // Behind a reverse proxy: TRUSTED_PROXIES lists it, so the real
        // client IP (for rate limits and the audit log) and https are seen.
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies === ['*'] ? '*' : $proxies);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'code', 'existing_password', 'api_key', ...SiteSettings::SECRET]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
