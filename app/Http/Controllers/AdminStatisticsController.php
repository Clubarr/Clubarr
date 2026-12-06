<?php

namespace App\Http\Controllers;

use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Watching;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

final class AdminStatisticsController
{
    public function show(Request $request, Watching $watching): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $days = (int) $request->string('days')->value();
        $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;

        return Inertia::render('AdminStatistics', StudioLayout::for($admin, 'admin-statistics') + [
            'days' => $days, 'enabled' => $watching->enabled(),
            'liveUrl' => AdminRole::can($admin, Permission::STATISTICS_LIVE) ? route('filament.admin.studio.statistics.live') : null,
            'statsUrl' => route('filament.admin.studio.statistics'),
            'summary' => $watching->enabled() ? Inertia::defer(fn () => Cache::remember('clubarr:admin-stats:'.$days, 600, function () use ($watching, $days): array {
                $since = now()->subDays($days)->getTimestamp();
                $plays = array_values(array_filter($watching->yearPlays(), fn ($play) => (strtotime((string) ($play['started_at'] ?? '')) ?: 0) >= $since));
                $summary = Watching::summarize($plays, $days);
                $summary['modes'] = collect($plays)->countBy(fn (array $play) => Watching::playbackMode($play) ?? 'unknown')->all();
                if ($days === 365) {
                    $summary['days'] = collect($summary['days'])->groupBy(fn (float $hours, string $date) => substr($date, 0, 7), preserveKeys: true)
                        ->map(fn ($hours) => round($hours->sum(), 1))->all();
                }
                $summary['servers'] = collect($plays)->groupBy(fn (array $play): string => (string) ($play['server_id'] ?? $play['server_name'] ?? $play['server_type'] ?? ''))
                    ->map(fn ($rows) => [
                        'name' => (string) ($rows->first()['server_name'] ?? ucfirst((string) ($rows->first()['server_type'] ?? ''))),
                        'plays' => $rows->count(),
                        'hours' => round($rows->sum(fn (array $play) => max(0, (int) ($play['duration_ms'] ?? $play['watched_ms'] ?? 0))) / 3600000, 1),
                    ])->sortByDesc('hours')->values();
                $names = ServerAccount::with(['user:id,name', 'mediaServer:id,type'])->whereNotNull('remote_username')->get()
                    ->mapWithKeys(fn (ServerAccount $account) => [
                        $account->mediaServer->type->value.'|'.strtolower((string) $account->remote_username) => $account->user->name,
                    ]);
                $people = collect($summary['people']);
                $summary['viewerCount'] = $people->filter()->count();
                $summary['people'] = $people->take(10)->map(fn ($hours, $key) => [
                    'name' => $names[$key] ?? explode('|', $key, 2)[1] ?? $key, 'hours' => $hours,
                ])->values();

                return $summary;
            })) : null,
        ]);
    }

    public function live(Request $request, Watching $watching): JsonResponse
    {
        abort_unless(AdminRole::can($request->user(), Permission::STATISTICS_LIVE), 403);

        return response()->json($watching->live())->header('Cache-Control', 'private, no-store');
    }
}
