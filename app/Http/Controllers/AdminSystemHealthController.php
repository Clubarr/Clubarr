<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Health\SystemHealth;
use App\Services\UpdateCheck;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The System Health Center: the SystemHealth snapshot (schema 1), shown part by part. */
final class AdminSystemHealthController
{
    public function show(Request $request, SystemHealth $health): Response
    {
        /** @var User $admin */
        $admin = $request->user();

        return Inertia::render('AdminSystemHealth', StudioLayout::for($admin, 'system') + [
            'snapshot' => Inertia::defer(fn () => $health->snapshot()),
            'jsonUrl' => route('filament.admin.studio.health'),
            'releasesUrl' => UpdateCheck::releasesPage(),
            'php' => PHP_VERSION,
            'environment' => [
                'queue' => (string) config('queue.default'),
                'cache' => (string) config('cache.default'),
                'timezone' => (string) config('app.timezone'),
            ],
        ]);
    }
}
