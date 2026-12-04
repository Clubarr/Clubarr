<?php

namespace App\Http\Controllers;

use App\MediaServers\MediaServerException;
use App\Models\User;
use App\Models\Wish;
use App\Services\Requests as MediaRequests;
use App\Services\WishCatalog;
use App\Services\Wishes;
use App\Support\CatalogPoster;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class MemberWishesController
{
    public function show(Request $request, WishCatalog $catalog, MediaRequests $requests): Response
    {
        abort_unless(Wishes::enabled(), 403);
        /** @var User $member */
        $member = $request->user();
        $votes = $member->belongsToMany(Wish::class, 'wish_votes')->pluck('wishes.id')->map(fn ($id) => (int) $id)->all();
        $canRequest = $member->hasActiveAccess() && $requests->availableFor($member) && $requests->remaining($member) !== 0;
        $usesSeerr = $requests->usesSeerr();

        return Inertia::render('MemberWishes', StudioLayout::for($member, 'wishes') + [
            'open' => Wish::query()->with('mediaRequest')->where('status', 'open')->orderByDesc('votes')->orderByDesc('id')->limit(60)->get()->map(fn (Wish $wish) => [
                'id' => $wish->id, 'title' => $wish->title, 'poster' => CatalogPoster::url($wish->catalog['poster'] ?? null), 'year' => $wish->catalog['year'] ?? null, 'note' => $wish->note, 'votes' => $wish->votes,
                'request' => Wishes::requestProgress($wish),
                'requestUrl' => $canRequest && ! $wish->requestInProgress() && $wish->mediaRequest?->status !== 'available'
                    ? WishCatalog::requestUrl($wish->title, $wish->catalog, $usesSeerr) : null,
                'voted' => in_array($wish->id, $votes, true), 'voteUrl' => route('filament.app.studio.wishes.vote', $wish),
            ]),
            'decided' => Wish::query()->with('mediaRequest')->where('status', '!=', 'open')->where('decided_at', '>', now()->subDays(60))
                ->latest('decided_at')->limit(30)->get()->map(fn (Wish $wish) => [
                    'id' => $wish->id, 'title' => $wish->title, 'poster' => CatalogPoster::url($wish->catalog['poster'] ?? null), 'year' => $wish->catalog['year'] ?? null, 'answer' => $wish->answer,
                    'status' => Wish::statuses()[$wish->status] ?? $wish->status, 'added' => $wish->status === 'added',
                    'request' => Wishes::requestProgress($wish),
                ]),
            'catalogTypes' => array_keys(array_filter($catalog->sources())),
            'canRequest' => $canRequest,
            'lookupUrl' => route('filament.app.studio.wishes.lookup'),
            'storeUrl' => route('filament.app.studio.wishes.store'),
        ]);
    }

    public function store(Request $request, Wishes $wishes, WishCatalog $catalog): RedirectResponse
    {
        abort_unless(Wishes::enabled(), 403);
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate([
            'title' => ['required_without:catalog_key', 'nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
            'catalog_key' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/D'],
        ]);
        $selected = isset($data['catalog_key']) ? $catalog->selected($member, $data['catalog_key']) : null;
        if (isset($data['catalog_key']) && $selected === null) {
            throw ValidationException::withMessages(['catalog_key' => __('Search for the title again or enter it manually.')]);
        }
        $wishes->wish($member, $selected['title'] ?? $data['title'], $data['note'] ?? null, $selected);
        Inertia::flash('notice', __('Wished for! Others can vote for it now.'));

        return to_route('filament.app.studio.wishes');
    }

    public function lookup(Request $request, WishCatalog $catalog): JsonResponse
    {
        abort_unless(Wishes::enabled(), 403);
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['type' => ['required', 'in:movie,tv'], 'q' => ['required', 'string', 'min:2', 'max:100']]);
        try {
            return response()->json(['results' => $catalog->lookup($member, $data['type'], trim($data['q']))])->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException) {
            return response()->json(['message' => __('The catalogue is unavailable. You can enter the title manually.')], 503);
        }
    }

    public function vote(Request $request, Wish $wish, Wishes $wishes): RedirectResponse
    {
        abort_unless(Wishes::enabled(), 403);
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $wishes->vote($wish, $member, $data['on']);

        return to_route('filament.app.studio.wishes');
    }
}
