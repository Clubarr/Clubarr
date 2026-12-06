<?php

namespace App\Http\Controllers;

use App\MediaServers\MediaServerException;
use App\Models\ExtensionRequest;
use App\Models\MediaServer;
use App\Models\User;
use App\Models\Wish;
use App\Services\Audit;
use App\Services\DirectRequests;
use App\Services\MemberRequests;
use App\Services\Requests;
use App\Services\Wishes;
use App\Support\AdminRole;
use App\Support\CatalogPoster;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AdminDecisionsController
{
    public function extensions(Request $request): Response
    {
        $admin = $this->admin($request);
        $statuses = ['pending' => __('Waiting'), 'approved' => __('Approved'), 'declined' => __('Declined')];
        $data = $request->validate(['status' => ['nullable', Rule::in(['all', ...array_keys($statuses)])]]);
        $status = $data['status'] ?? 'pending';
        $records = ExtensionRequest::with('user:id,name,access_expires_at')
            ->whereHas('user', fn ($query) => $query->where('is_admin', false))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(20)->withQueryString()->through(fn (ExtensionRequest $extension) => [
                'id' => $extension->id, 'title' => $extension->user->name, 'note' => $extension->note,
                'status' => $extension->status, 'label' => $extension->status === 'approved' ? __('+:days days', ['days' => $extension->days]) : ($statuses[$extension->status] ?? $extension->status),
                'time' => $extension->created_at?->diffForHumans(), 'ends' => $extension->user->access_expires_at?->translatedFormat('j M Y'),
                'url' => route('filament.admin.studio.extensions.decide', $extension),
                'memberUrl' => route('filament.admin.studio.members.detail', $extension->user),
            ]);

        return Inertia::render('AdminDecisions', StudioLayout::for($admin, 'admin-extensions') + compact('records', 'status', 'statuses'));
    }

    public function wishes(Request $request, DirectRequests $direct): Response
    {
        $admin = $this->admin($request);
        $statuses = Wish::statuses();
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['all', ...array_keys($statuses)])],
            'search' => ['nullable', 'string', 'max:150'],
            'sort' => ['nullable', Rule::in(['votes', 'newest'])],
        ]);
        $status = $data['status'] ?? 'open';
        $search = trim($data['search'] ?? '');
        $sort = $data['sort'] ?? 'votes';
        $targets = AdminRole::can($admin, Permission::REQUESTS) && ! app(Requests::class)->usesSeerr()
            ? collect($direct->sharedSources())->map(fn (MediaServer $server, string $type) => [
                'id' => $server->id, 'name' => $type === 'movie' ? 'Radarr' : 'Sonarr', 'types' => [$type],
            ])->values()->all() : [];
        $records = Wish::with(['user:id,name', 'mediaRequest'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($sort === 'votes', fn ($query) => $query->orderByDesc('votes'))
            ->latest('id')->paginate(20)->withQueryString()->through(fn (Wish $wish) => [
                'id' => $wish->id, 'title' => $wish->title, 'poster' => CatalogPoster::url($wish->catalog['poster'] ?? null), 'year' => $wish->catalog['year'] ?? null, 'note' => $wish->note, 'status' => $wish->status,
                'label' => $statuses[$wish->status] ?? $wish->status, 'time' => $wish->created_at?->diffForHumans(),
                'who' => $wish->user?->name, 'votes' => $wish->votes, 'answer' => $wish->answer,
                'url' => route('filament.admin.studio.wishes.decide', $wish),
                'request' => Wishes::requestProgress($wish),
                'inProgress' => $wish->requestInProgress(),
                'catalogType' => $wish->catalog['type'] ?? null,
                'queueUrl' => $targets !== [] && $wish->catalog !== null && $wish->status === 'open' && ! $wish->requestInProgress()
                    && $wish->mediaRequest?->status !== 'available' ? route('filament.admin.studio.wishes.queue', $wish) : null,
                'quoteUrl' => $targets !== [] && $wish->catalog !== null ? route('filament.admin.studio.wishes.quote', $wish) : null,
                'removeUrl' => ! $wish->requestInProgress() ? route('filament.admin.studio.wishes.remove', $wish) : null,
            ]);

        return Inertia::render('AdminDecisions', StudioLayout::for($admin, 'admin-wishes') + compact('records', 'status', 'statuses', 'search', 'sort', 'targets'));
    }

    public function decideExtension(Request $request, ExtensionRequest $extension, MemberRequests $requests): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'declined'])],
            'days' => ['exclude_unless:decision,approved', 'required', 'integer', 'between:1,3650'],
            'answer' => ['exclude_unless:decision,declined', 'nullable', 'string', 'max:1000'],
        ]);

        return $this->decide('extension', $extension->id, function () use ($extension, $requests, $data): bool {
            $current = $extension->fresh('user');
            if ($current === null || $current->status !== 'pending' || $current->user->is_admin) {
                return false;
            }
            if ($data['decision'] === 'approved') {
                $requests->approve($current, $data['days']);
            } else {
                $requests->decline($current, $data['answer'] ?? null);
            }

            return true;
        });
    }

    public function decideWish(Request $request, Wish $wish, Wishes $wishes): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['added', 'declined'])],
            'answer' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->decide('wish', $wish->id, function () use ($wish, $wishes, $data): bool {
            $current = $wish->fresh();
            if ($current === null || $current->status !== 'open' || $current->requestInProgress()) {
                return false;
            }
            $wishes->decide($current, $data['decision'], $data['answer'] ?? null);

            return true;
        });
    }

    public function quoteWish(Request $request, Wish $wish, DirectRequests $direct): JsonResponse
    {
        abort_unless(AdminRole::can($this->admin($request), Permission::REQUESTS), 403);
        $data = $request->validate(['target' => ['required', 'integer', 'min:1']]);
        [$type, $id] = $this->requestableWish($wish);
        try {
            $server = $direct->wishDestination((int) $data['target'], $type);

            return response()->json($direct->quote($server, $type, $id))->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException) {
            return response()->json(['message' => __('Could not check the catalogue on this server.')], 409);
        }
    }

    public function queueWish(Request $request, Wish $wish, DirectRequests $direct): RedirectResponse
    {
        $admin = $this->admin($request);
        abort_unless(AdminRole::can($admin, Permission::REQUESTS), 403);
        $data = $request->validate([
            'target' => ['required', 'integer', 'min:1'],
            'season' => ['required', 'integer', 'min:0'],
            'cost' => ['required', 'integer', 'between:1,1000'],
        ]);

        return $this->decide('wish', $wish->id, function () use ($admin, $wish, $direct, $data): bool {
            $current = $wish->fresh('mediaRequest');
            if ($current === null) {
                return false;
            }
            [$type, $id] = $this->requestableWish($current);
            try {
                $server = $direct->wishDestination((int) $data['target'], $type);
                $direct->submitWish($admin, $current, $server, $type, $id, (int) $data['season'], (int) $data['cost']);
            } catch (MediaServerException) {
                throw ValidationException::withMessages(['target' => __('The wish could not be queued. Check the connection or reload availability.')]);
            }

            return true;
        }, __('Wish queued. Its import status will update here.'));
    }

    /** @return array{string, int} */
    private function requestableWish(Wish $wish): array
    {
        $type = $wish->catalog['type'] ?? '';
        $id = (int) ($wish->catalog['id'] ?? 0);
        abort_unless($wish->status === 'open' && ! $wish->requestInProgress() && $wish->mediaRequest?->status !== 'available'
            && in_array($type, ['movie', 'tv'], true) && $id > 0, 409);

        return [$type, $id];
    }

    public function removeWish(Request $request, Wish $wish): RedirectResponse
    {
        $this->admin($request);

        return $this->decide('wish', $wish->id, function () use ($wish): bool {
            if ($wish->mediaRequest()->exists() || ! Wish::whereKey($wish->id)->delete()) {
                return false;
            }
            Audit::log('wish.removed', null, ['title' => $wish->title]);

            return true;
        }, __('Wish removed.'));
    }

    private function decide(string $type, int $id, callable $action, ?string $notice = null): RedirectResponse
    {
        $lock = Cache::lock('clubarr:admin-decision:'.$type.':'.$id, 120);
        if (! $lock->get()) {
            Inertia::flash('notice', __('Another administrator is handling this item.'));

            return back(303);
        }
        try {
            $saved = $action();
        } finally {
            $lock->release();
        }
        Inertia::flash('notice', $saved ? ($notice ?? __('Decision saved.')) : __('This item no longer needs a decision.'));

        return back(303);
    }

    private function admin(Request $request): User
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && $admin->is_admin, 403);

        return $admin;
    }
}
