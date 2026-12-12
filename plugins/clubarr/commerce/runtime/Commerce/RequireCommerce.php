<?php

namespace App\Commerce;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireCommerce
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(CommerceMode::class)->setupVisible(), 404);

        return $next($request);
    }
}
