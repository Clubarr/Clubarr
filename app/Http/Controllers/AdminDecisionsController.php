<?php

namespace App\Http\Controllers;

use App\Models\ExtensionRequest;
use App\Models\User;
use App\Models\Wish;
use App\Services\Audit;
use App\Services\MemberRequests;
use App\Services\WishCatalog;
use App\Services\Wishes;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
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

    public function wishes(Request $request): Response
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
        $records = Wish::with('user:id,name')
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($sort === 'votes', fn ($query) => $query->orderByDesc('votes'))
            ->latest('id')->paginate(20)->withQueryString()->through(fn (Wish $wish) => [
                'id' => $wish->id, 'title' => $wish->title, 'poster' => WishCatalog::posterUrl($wish->catalog['poster'] ?? null), 'year' => $wish->catalog['year'] ?? null, 'note' => $wish->note, 'status' => $wish->status,
                'label' => $statuses[$wish->status] ?? $wish->status, 'time' => $wish->created_at?->diffForHumans(),
                'who' => $wish->user?->name, 'votes' => $wish->votes, 'answer' => $wish->answer,
                'url' => route('filament.admin.studio.wishes.decide', $wish),
                'removeUrl' => route('filament.admin.studio.wishes.remove', $wish),
            ]);

        return Inertia::render('AdminDecisions', StudioLayout::for($admin, 'admin-wishes') + compact('records', 'status', 'statuses', 'search', 'sort'));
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
            if ($current === null || $current->status !== 'open') {
                return false;
            }
            $wishes->decide($current, $data['decision'], $data['answer'] ?? null);

            return true;
        });
    }

    public function removeWish(Request $request, Wish $wish): RedirectResponse
    {
        $this->admin($request);

        return $this->decide('wish', $wish->id, function () use ($wish): bool {
            if (! Wish::whereKey($wish->id)->delete()) {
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
