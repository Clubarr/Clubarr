<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Health\IntegrationHealth;
use App\Services\Health\SystemHealth;
use App\Services\UpdateCheck;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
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
            'forgetIntegrationUrl' => AdminRole::full($admin) ? route('filament.admin.studio.system.forget-integration') : null,
            'releasesUrl' => UpdateCheck::releasesPage(),
            'php' => PHP_VERSION,
            'environment' => [
                'queue' => (string) config('queue.default'),
                'cache' => (string) config('cache.default'),
                'timezone' => (string) config('app.timezone'),
            ],
        ]);
    }

    public function forgetIntegration(Request $request): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && AdminRole::full($admin), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'host' => ['required', 'string', 'max:255'], 'endpoint' => ['nullable', 'string', 'max:512'], 'confirm' => ['accepted']]);
        if (IntegrationHealth::forgetObserved($data['name'], $data['host'], $data['endpoint'] ?? null)) {
            Audit::log('integration.health_forgotten', null, ['name' => $data['name'], 'host' => $data['host'], 'endpoint' => $data['endpoint'] ?? null], $admin->id);
        }

        return redirect()->route('filament.admin.studio.system');
    }
}
