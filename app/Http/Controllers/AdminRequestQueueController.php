<?php

namespace App\Http\Controllers;

use App\Integrations\ArrRequests;
use App\MediaServers\MediaServerException;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\DirectRequests;
use App\Services\RequestControlCenter;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

final class AdminRequestQueueController
{
    public function show(Request $request, DirectRequests $direct, RequestControlCenter $center): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::REQUESTS), 403);
        $destinations = MediaServer::query()->whereIn('id', $direct->destinationIds())->orderBy('name')->get()
            ->flatMap(fn (MediaServer $server) => array_map(fn (string $type) => [
                'id' => $server->id.':'.$type,
                'label' => $server->name.' · '.($type === 'movie' ? 'Radarr' : 'Sonarr'),
                'url' => route('filament.admin.studio.requests.queue.issues', [$server, $type]),
            ], $direct->types($server)))->values()->all();
        $recent = MediaRequest::query()->whereNotNull('arr_title_id')
            ->where(fn ($query) => $query->whereNotNull('last_error')->orWhereIn('status', ['expired', 'cancelled']))
            ->latest('id')->paginate(20)->withQueryString()->through(fn (MediaRequest $entry) => [
                'id' => $entry->id, 'title' => $entry->title, 'server' => $entry->server_name, 'status' => $entry->status,
                'deadline' => $entry->expires_at?->translatedFormat('j M Y, H:i'), 'refund' => $entry->refunded_units,
                'nextRetry' => RequestControlCenter::canRetry($entry) ? $entry->next_check_at?->translatedFormat('j M Y, H:i') : null,
                'error' => match ($entry->last_error) {
                    'send' => __('Arr could not accept this request.'),
                    'check' => __('Clubarr could not read import progress from Arr.'),
                    default => $entry->status === 'expired' ? __('The deadline passed before everything was imported.') : __('The destination or access was unavailable.'),
                },
                'retryUrl' => RequestControlCenter::canRetry($entry) ? route('filament.admin.studio.requests.queue.retry', $entry) : null,
            ]);

        return Inertia::render('AdminRequestQueue', StudioLayout::for($admin, 'request-queue') + compact('destinations', 'recent') + ['center' => $center->for($admin, $request)]);
    }

    public function detail(Request $request, MediaRequest $mediaRequest, RequestControlCenter $center): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::REQUESTS), 403);

        return Inertia::render('AdminRequestDetail', StudioLayout::for($admin, 'request-queue') + ['detail' => $center->detail($admin, $mediaRequest)]);
    }

    public function download(MediaRequest $mediaRequest): JsonResponse
    {
        abort_unless(AdminRole::can(null, Permission::REQUESTS), 403);
        abort_if($mediaRequest->arr_title_id === null || ! in_array($mediaRequest->type, ['movie', 'tv'], true), 404);
        $server = $mediaRequest->mediaServer;
        abort_if($server === null || ! $server->is_enabled, 404);
        try {
            $arr = $this->connection($server, $mediaRequest->type);

            return response()->json($arr->downloadObservation($mediaRequest->arr_title_id) + ['observedAt' => now()->toIso8601String()])->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException) {
            return response()->json(['message' => __('Could not read the download queue from Arr.')], 503)->header('Cache-Control', 'private, no-store');
        }
    }

    public function issues(MediaServer $server, string $type): JsonResponse
    {
        try {
            $arr = $this->connection($server, $type);

            return response()->json($arr->queueIssues())->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException) {
            return response()->json(['message' => __('Could not read the download queue from Arr.')], 503)->header('Cache-Control', 'private, no-store');
        }
    }

    public function refresh(MediaServer $server, string $type): JsonResponse
    {
        try {
            $arr = $this->connection($server, $type);
            $arr->refreshDownloads();
            Audit::log('request.downloads_refreshed', $server, ['type' => $type]);

            return response()->json(['message' => __('Arr was asked to recheck its downloads.')], 202);
        } catch (MediaServerException) {
            return response()->json(['message' => __('Arr could not start a download recheck.')], 503)->header('Cache-Control', 'private, no-store');
        }
    }

    public function retry(MediaRequest $mediaRequest): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::REQUESTS), 403);
        $saved = Cache::lock('clubarr:media-request:'.$mediaRequest->id, 180)->get(function () use ($mediaRequest): bool {
            $updated = MediaRequest::whereKey($mediaRequest->id)->whereNotNull('arr_title_id')->whereNotNull('last_error')
                ->whereIn('status', MediaRequest::ACTIVE)->where('expires_at', '>', now())->update(['next_check_at' => now()]);
            if ($updated > 0) {
                Audit::log('request.retry_scheduled', $mediaRequest);
            }

            return $updated > 0;
        });
        Inertia::flash('notice', $saved ? __('Retry scheduled.') : __('This request is already being checked or its deadline has passed.'));

        return back(303);
    }

    private function connection(MediaServer $server, string $type): ArrRequests
    {
        abort_unless(AdminRole::can(null, Permission::REQUESTS), 403);
        $arr = $server->is_enabled ? ArrRequests::forServer($server, $type) : null;
        abort_if($arr === null, 404);

        return $arr;
    }
}
