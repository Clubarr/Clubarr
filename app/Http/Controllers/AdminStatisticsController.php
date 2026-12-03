<?php

namespace App\Http\Controllers;

use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Watching;
use App\Support\StudioLayout;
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
            'statsUrl' => route('filament.admin.studio.statistics'),
            'summary' => $watching->enabled() ? Inertia::defer(fn () => Cache::remember('clubarr:admin-stats:'.$days, 600, function () use ($watching, $days): array {
                $since = now()->subDays($days)->getTimestamp();
                $plays = array_values(array_filter($watching->yearPlays(), fn ($play) => (strtotime((string) ($play['started_at'] ?? '')) ?: 0) >= $since));
                $summary = Watching::summarize($plays, min($days, 90));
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
}
