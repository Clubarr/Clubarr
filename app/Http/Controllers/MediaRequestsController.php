<?php

namespace App\Http\Controllers;

use App\Integrations\Seerr;
use App\MediaServers\MediaServerException;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\DirectRequests;
use App\Services\Discovery;
use App\Services\MemberDashboard;
use App\Services\MemberHighlights;
use App\Services\RequestArtwork;
use App\Services\Requests as MediaRequests;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MediaRequestsController
{
    public function requests(Request $request, MediaRequests $service, DirectRequests $direct): Response
    {
        /** @var User $member */
        $member = $request->user();
        $usesSeerr = $service->usesSeerr();
        $targets = $usesSeerr ? collect() : $direct->targets($member);
        $seerr = $usesSeerr && $member->seerr_access && $member->hasActiveAccess() && $service->enabled();

        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $sources = $targets->isEmpty() ? [] : $direct->sharedSources();
        $types = array_keys($sources);
        $type = in_array($request->string('type')->value(), $types, true) ? $request->string('type')->value() : ($types[0] ?? '');
        $target = $sources[$type] ?? null;
        $targetId = $target->id ?? 0;

        $historyDestinations = $service->historyDestinations($member);
        $requestedDestination = $request->string('historyServer')->value();
        $historyDestination = in_array($requestedDestination, array_column($historyDestinations, 'id'), true) ? $requestedDestination : 'all';
        $historyLimit = min(100, max(20, $request->integer('historyLimit', 20)));
        $canRequest = $seerr || $targets->isNotEmpty();
        $canVerifyPlayback = $target !== null && $direct->playbackAccounts($member)->isNotEmpty();

        return Inertia::render('MemberRequests', StudioLayout::for($member, 'requests') + [
            'search' => $search,
            'requestTitleId' => $request->integer('titleId'),
            'requestTitleType' => $request->string('type')->value(),
            'target' => $targetId,
            'type' => $type,
            'contentTypes' => $types,
            'canVerifyPlayback' => $canVerifyPlayback,
            'targets' => $targets->map(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'types' => $direct->types($server),
                'canVerifyPlayback' => $canVerifyPlayback,
            ]),
            'seerrEnabled' => $seerr,
            'requestAccess' => $canRequest ? null : $service->accessSummary($member),
            'enableOwnUrl' => ! $member->seerr_access && AdminRole::full($member) ? route('filament.admin.studio.members.requests', $member) : null,
            'ownAdminUrl' => AdminRole::full($member) ? route('filament.admin.studio.members.detail', $member).'#request-access' : null,
            'quoteUrl' => route('filament.app.studio.requests.quote'),
            'titleUrl' => route('filament.app.studio.requests.title', ['type' => 'TITLE_TYPE', 'id' => 'TITLE_ID']),
            // Popular and coming titles (Phase 4); choosing one searches for it below.
            'discover' => $canRequest ? Inertia::defer(fn () => [
                'popular' => app(Discovery::class)->popular($member), 'upcoming' => app(Discovery::class)->upcoming($member),
            ], group: 'discover') : null,
            'browse' => $member->hasActiveAccess() && $search === ''
                ? Inertia::defer(fn () => app(MemberDashboard::class)->browse($member), group: 'browse') : null,
            'recommendations' => $member->hasActiveAccess() && $search === ''
                ? Inertia::defer(fn () => app(MemberHighlights::class)->recommendations($member), group: 'recommendations') : null,
            'catalog' => $canRequest && $search !== '' ? Inertia::optional(function () use ($service, $direct, $member, $search, $target, $type): array {
                try {
                    if ($target !== null) {
                        return ['results' => $direct->search($target, $search, $type), 'error' => null];
                    }

                    return ['results' => array_map(function (array $title): array {
                        app(RequestArtwork::class)->primeSeerr($title);
                        $poster = ltrim((string) $title['poster'], '/');
                        $title['poster'] = $poster !== '' ? route('filament.app.tmdb', ['file' => $poster]) : null;
                        $title['idKind'] = 'tmdb';

                        return $title;
                    }, $service->search($member, $search)), 'error' => null];
                } catch (Throwable $error) {
                    if (! $error instanceof MediaServerException) {
                        report($error);
                    }

                    return ['results' => [], 'error' => __('The request catalogue is currently unavailable. Try again in a moment.')];
                }
            }) : null,
            'playback' => $canVerifyPlayback && $search !== '' ? Inertia::optional(fn () => $direct->watchMatches($member, $search, $type)) : null,
            'history' => Inertia::optional(fn () => $service->recent($member, $historyLimit, $historyDestination, $member->seerr_access)),
            'historyDestinations' => $historyDestinations,
            'historyServer' => $historyDestination,
            'historyLimit' => $historyLimit,
            'catalogEnabled' => $canRequest,
            'hasActiveAccess' => $member->hasActiveAccess(),
            'mailEnabled' => app(SiteSettings::class)->get('mail_enabled') === '1',
            'remaining' => $service->remaining($member),
            // The week's allowance, so the page can show how much of it is left.
            'quotaLimit' => $member->request_limit,
            'canSubmit' => $canRequest && $member->hasActiveAccess(),
            'submitUrl' => route('filament.app.studio.requests.store'),
            'submissionUrl' => route('filament.app.studio.requests.submission', ['key' => 'SUBMISSION_KEY']),
        ]);
    }

    public function quoteRequest(Request $request, DirectRequests $direct, MediaRequests $service): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_if($service->usesSeerr(), 403);
        $data = $request->validate([
            'target' => ['required', 'integer', 'min:1'],
            'type' => ['required', Rule::in(['movie', 'tv'])],
            'tmdb' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $target = $direct->server($member, (int) $data['target'], $data['type']);

            return response()->json($direct->quote($target, $data['type'], (int) $data['tmdb'], $member))->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException $error) {
            abort_if($error->status === 403, 403);

            return response()->json(['message' => __('Could not check availability. Try again in a moment.')], 409);
        }
    }

    /** Details for one title on the requests page; only for members who may request. */
    public function title(Request $request, string $type, int $id, MediaRequests $service, DirectRequests $direct): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
        $usesSeerr = $service->usesSeerr();
        $targets = $usesSeerr ? collect() : $direct->targets($member);
        $seerr = $usesSeerr && $member->seerr_access && $member->hasActiveAccess() && $service->enabled();
        abort_unless($seerr || $targets->isNotEmpty(), 403);
        // A page loaded before an integration switch must not resolve the same number in another catalogue.
        $idKind = $request->validate(['idKind' => ['sometimes', 'required', Rule::in(['tmdb', 'tvdb'])]])['idKind'] ?? null;
        abort_if($idKind !== null && $idKind !== MediaRequest::idKind($type, ! $usesSeerr), 409);

        // A declined, cancelled or expired request is not "mine": the title can be asked for again.
        $open = fn ($query) => $query->whereNull('status')->orWhereNotIn('status', MediaRequest::CLOSED);

        try {
            if ($usesSeerr) {
                $found = Seerr::fromSettings()?->details($type, $id);
                if ($found !== null) {
                    app(RequestArtwork::class)->primeSeerr($found);
                }
                $title = $found === null ? null : [
                    'name' => $found['title'], 'year' => $found['year'], 'overview' => $found['overview'],
                    'poster' => $found['poster'] !== null ? route('filament.app.tmdb', ['file' => ltrim($found['poster'], '/')]) : null,
                    'genres' => $found['genres'], 'runtime' => $found['runtime'],
                    'state' => match ($found['state']) {
                        'available' => 'available', 'partial' => 'partial', 'requested', 'processing' => 'requested', 'blocked' => 'unavailable', default => 'requestable',
                    },
                ];
                $mine = $member->mediaRequests()->where('type', $type)->where('tmdb_id', $id)
                    ->when($type === 'tv', fn ($query) => $query->whereNull('arr_title_id'))->where($open)->exists();
            } else {
                $source = $direct->sharedSources()[$type] ?? null;
                $title = $source !== null && $targets->contains($source) ? $direct->details($source, $type, $id, $member) : null;
                $mine = $member->mediaRequests()->where('type', $type)->where('arr_title_id', $id)->where($open)->exists();
            }
        } catch (Throwable $error) {
            if (! $error instanceof MediaServerException) {
                report($error);
            }

            return response()->json(['title' => null, 'error' => __('The request catalogue is currently unavailable. Try again in a moment.')])->header('Cache-Control', 'private, no-store');
        }
        abort_if($title === null, 404);

        $status = $title['state'] === 'requestable' && $mine ? 'requested' : $title['state'];

        return response()->json(['title' => [
            'type' => $type, 'id' => $id, 'name' => $title['name'], 'year' => $title['year'], 'overview' => $title['overview'],
            'poster' => $title['poster'], 'genres' => $title['genres'], 'runtime' => $title['runtime'],
            'status' => $status, 'requested_by_me' => $mine,
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, int $mediaRequest): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        /** @var MediaRequest $entry */
        $entry = $member->mediaRequests()->whereNotNull('ready_at')->findOrFail($mediaRequest);
        if ($entry->ready_read_at === null) {
            $entry->update(['ready_read_at' => now()]);
        }

        return back();
    }

    public function watch(Request $request, MediaRequest $mediaRequest, DirectRequests $direct): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $url = $direct->watchRequest($member, $mediaRequest);
        abort_if($url === null, 404);

        return redirect()->away($url);
    }

    public function submission(Request $request, string $key): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
        $saved = $member->mediaRequests()->where('submission_key', $key)->first(['id', 'status', 'arr_title_id']);

        return response()->json(['request' => $saved === null ? null : [
            'status' => $saved->status ?? 'requested',
            'anchor' => $saved->arr_title_id === null ? 'history-heading' : 'request-'.$saved->id,
        ]])->header('Cache-Control', 'private, no-store');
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
            'email' => ['nullable', 'boolean'],
            'submission_key' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/D'],
        ]);
        $target = (int) ($data['target'] ?? 0);
        abort_unless(($target === 0) === $service->usesSeerr(), 403);
        $submissionKey = $data['submission_key'] ?? null;
        if ($submissionKey !== null) {
            Log::withContext(['request_submission' => $submissionKey]);
        }

        try {
            if ($target > 0) {
                $direct->submit($member, $target, $data['type'], (int) $data['tmdb'], (int) ($data['season'] ?? 0), (int) ($data['cost'] ?? 0), $data['episodes'] ?? null, $request->boolean('email') && app(SiteSettings::class)->get('mail_enabled') === '1', $submissionKey);
            } else {
                abort_unless($service->enabled(), 403);
                $service->request($member, $data['type'], (int) $data['tmdb'], $submissionKey);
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
