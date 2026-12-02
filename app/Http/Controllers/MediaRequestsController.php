<?php

namespace App\Http\Controllers;

use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\DirectRequests;
use App\Services\Requests as MediaRequests;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MediaRequestsController
{
    public function requests(Request $request, MediaRequests $service, DirectRequests $direct): Response
    {
        /** @var User $member */
        $member = $request->user();
        $targets = $direct->targets($member);
        abort_unless($member->seerr_access && ($service->enabled() || $targets->isNotEmpty()), 403);

        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $targetId = $request->integer('target', $targets->first()->id ?? 0);
        abort_if(($targetId === 0 && ! $service->enabled()) || ($targetId !== 0 && ! $targets->contains('id', $targetId)), 403);
        $target = $targets->firstWhere('id', $targetId);
        $types = $target !== null ? $direct->types($target) : [];
        $type = in_array($request->string('type')->value(), $types, true) ? $request->string('type')->value() : ($types[0] ?? '');

        return Inertia::render('MemberRequests', StudioLayout::for($member, 'requests') + [
            'search' => $search,
            'target' => $targetId,
            'type' => $type,
            'targets' => $targets->map(fn (MediaServer $server) => ['id' => $server->id, 'name' => $server->name, 'types' => $direct->types($server)]),
            'seerrEnabled' => $service->enabled(),
            'quoteUrl' => route('filament.app.studio.requests.quote'),
            'catalog' => Inertia::defer(function () use ($service, $direct, $member, $search, $target, $type): array {
                try {
                    $results = $target === null ? $service->search($member, $search) : $direct->search($target, $search, $type);

                    return ['results' => array_map(function (array $title): array {
                        $poster = ltrim((string) $title['poster'], '/');
                        $title['poster'] = $poster !== '' ? route('filament.app.tmdb', ['file' => $poster]) : null;

                        return $title;
                    }, $results), 'error' => null];
                } catch (MediaServerException) {
                    return ['results' => [], 'error' => __('The request catalogue is currently unavailable. Try again in a moment.')];
                }
            }),
            'history' => Inertia::defer(fn () => $service->recent($member), group: 'history'),
            'remaining' => $service->remaining($member),
            'canSubmit' => $member->hasActiveAccess(),
            'submitUrl' => route('filament.app.studio.requests.store'),
        ]);
    }

    public function quoteRequest(Request $request, DirectRequests $direct): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate([
            'target' => ['required', 'integer', 'min:1'],
            'type' => ['required', Rule::in(['movie', 'tv'])],
            'tmdb' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $target = $direct->server($member, (int) $data['target']);

            return response()->json($direct->quote($target, $data['type'], (int) $data['tmdb']))->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException $error) {
            abort_if($error->status === 403, 403);

            return response()->json(['message' => __('Could not check availability. Try again in a moment.')], 409);
        }
    }

    public function storeRequest(Request $request, MediaRequests $service, DirectRequests $direct): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($service->availableFor($member), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(['movie', 'tv'])],
            'tmdb' => ['required', 'integer', 'min:1'],
            'target' => ['nullable', 'integer', 'min:0'],
            'season' => ['nullable', 'integer', 'min:0'],
            'cost' => ['nullable', 'integer', 'min:1'],
            'episodes' => ['nullable', 'array', 'list', 'min:1', 'max:1000'],
            'episodes.*' => ['integer', 'min:1', 'distinct'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $target = (int) ($data['target'] ?? 0);

        try {
            if ($target > 0) {
                $direct->submit($member, $target, $data['type'], (int) $data['tmdb'], (int) ($data['season'] ?? 0), (int) ($data['cost'] ?? 0), $data['episodes'] ?? null);
            } else {
                abort_unless($service->enabled(), 403);
                $service->request($member, $data['type'], (int) $data['tmdb']);
            }
        } catch (MediaServerException $error) {
            abort_if($error->status === 403, 403);
            throw ValidationException::withMessages([
                'request' => $error->status === null ? $error->getMessage() : __('The request service is currently unavailable.'),
            ]);
        }

        Inertia::flash('requestCreated', $target > 0 ? __('Request queued. You can follow it below.') : __('Requested. You can follow it below.'));
        $params = $target > 0 || array_key_exists('target', $data) ? ['target' => $target, 'type' => $data['type']] : [];

        return to_route('filament.app.studio.requests', $params + array_filter(['search' => $data['search'] ?? null]));
    }
}
