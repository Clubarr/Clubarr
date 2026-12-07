<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The API key must have this scope (keys from before scopes keep what they could do). */
class RequireApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $key = $request->attributes->get('api_key');
        if (! $key instanceof ApiKey || ! $key->allows($scope)) {
            return response()->json(['message' => 'This key lacks the scope '.$scope.'.'], 403);
        }

        return $next($request);
    }
}
