<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SiteSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RecordMemberActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $member = $request->user();
        if ($member instanceof User && ! $member->is_admin && $member->disabled_at === null
            && $response->isSuccessful() && ! $request->headers->has('X-Inertia-Partial-Data')
            && ! $request->headers->has('Purpose') && ! $request->headers->has('Sec-Purpose')
            && ($response->headers->has('X-Inertia') || str_starts_with((string) $response->headers->get('Content-Type'), 'text/html'))
            && ((int) app(SiteSettings::class)->get('inactive_days') > 0 || app(SiteSettings::class)->get('inactivity_scope') === 'server')) {
            $now = now();
            $recent = $now->copy()->subHour();
            if ($member->last_portal_activity_at === null || $member->last_portal_activity_at->lte($recent)) {
                User::whereKey($member->id)->whereNull('disabled_at')
                    ->where(fn ($query) => $query->whereNull('last_portal_activity_at')->orWhere('last_portal_activity_at', '<=', $recent))
                    ->update(['last_portal_activity_at' => $now]);
            }
        }

        return $response;
    }
}
