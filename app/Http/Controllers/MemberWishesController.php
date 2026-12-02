<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Wish;
use App\Services\Wishes;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MemberWishesController
{
    public function show(Request $request): Response
    {
        abort_unless(Wishes::enabled(), 403);
        /** @var User $member */
        $member = $request->user();
        $votes = $member->belongsToMany(Wish::class, 'wish_votes')->pluck('wishes.id')->map(fn ($id) => (int) $id)->all();

        return Inertia::render('MemberWishes', StudioLayout::for($member, 'wishes') + [
            'open' => Wish::query()->where('status', 'open')->orderByDesc('votes')->orderByDesc('id')->limit(60)->get()->map(fn (Wish $wish) => [
                'id' => $wish->id, 'title' => $wish->title, 'note' => $wish->note, 'votes' => $wish->votes,
                'voted' => in_array($wish->id, $votes, true), 'voteUrl' => route('filament.app.studio.wishes.vote', $wish),
            ]),
            'decided' => Wish::query()->where('status', '!=', 'open')->where('decided_at', '>', now()->subDays(60))
                ->latest('decided_at')->limit(30)->get()->map(fn (Wish $wish) => [
                    'id' => $wish->id, 'title' => $wish->title, 'answer' => $wish->answer,
                    'status' => Wish::statuses()[$wish->status] ?? $wish->status, 'added' => $wish->status === 'added',
                ]),
            'storeUrl' => route('filament.app.studio.wishes.store'),
        ]);
    }

    public function store(Request $request, Wishes $wishes): RedirectResponse
    {
        abort_unless(Wishes::enabled(), 403);
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['title' => ['required', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:500']]);
        $wishes->wish($member, $data['title'], $data['note'] ?? null);
        Inertia::flash('notice', __('Wished for! Others can vote for it now.'));

        return to_route('filament.app.studio.wishes');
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
