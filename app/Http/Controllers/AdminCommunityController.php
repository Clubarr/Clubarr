<?php

namespace App\Http\Controllers;

use App\Models\Challenge;
use App\Models\ClubPost;
use App\Models\MediaServer;
use App\Models\MovieNight;
use App\Models\User;
use App\Services\Audit;
use App\Services\Club;
use App\Services\MemberHistory;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AdminCommunityController
{
    public function posts(Request $request): Response
    {
        $search = mb_substr($request->string('search')->trim()->value(), 0, 150);
        $filter = $request->string('filter')->value();
        $records = ClubPost::with('author:id,name')->orderByDesc('reports')->latest('id')
            ->when($search !== '', fn ($query) => $query->where('body', 'like', '%'.$search.'%'))
            ->when($filter === 'reported', fn ($query) => $query->where('reports', '>', 0))
            ->when($filter === 'hidden', fn ($query) => $query->whereNotNull('hidden_at'))
            ->paginate(20)->withQueryString()->through(fn (ClubPost $post) => [
                'id' => $post->id, 'body' => $post->body, 'reports' => $post->reports,
                'who' => $post->author->name ?? __('Former member'), 'comment' => $post->parent_id !== null,
                'hidden' => $post->hidden_at !== null, 'time' => $post->created_at?->diffForHumans(),
                'url' => route('filament.admin.studio.club-posts.moderate', $post),
            ]);

        return $this->page($request, 'club-moderation', compact('records', 'search', 'filter'));
    }

    public function moderate(Request $request, ClubPost $post, Club $club): RedirectResponse
    {
        $data = $request->validate(['keep' => ['required', 'boolean']]);
        $club->moderate($post, $data['keep']);

        return $this->done($data['keep'] ? __('Post is visible and reports cleared.') : __('Post hidden.'));
    }

    public function removePost(ClubPost $post): RedirectResponse
    {
        $post->delete();

        return $this->done(__('Post deleted.'));
    }

    public function movieNights(Request $request): Response
    {
        $records = MovieNight::withCount('attendees')->with('mediaServer:id,name')->orderByDesc('starts_at')->orderByDesc('id')
            ->paginate(20)->through(fn (MovieNight $night) => $night->only(['id', 'title', 'note', 'media_server_id', 'attendees_count']) + [
                'server' => $night->mediaServer->name ?? null,
                'starts_at' => $night->starts_at->format('Y-m-d\TH:i'), 'startLabel' => $night->starts_at->translatedFormat('j M Y, H:i'),
                'url' => route('filament.admin.studio.movie-nights.save', $night),
            ]);

        return $this->page($request, 'movie-nights', [
            'records' => $records, 'servers' => MediaServer::orderBy('name')->get(['id', 'name']),
            'saveUrl' => route('filament.admin.studio.movie-nights.save'),
        ]);
    }

    public function saveMovieNight(Request $request, ?MovieNight $night = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:now'],
            'media_server_id' => ['nullable', 'integer', 'exists:media_servers,id'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $creating = $night === null;
        $night ??= new MovieNight;
        $night->fill($data)->save();
        if ($creating) {
            Audit::log('movie_night.planned', $night, ['title' => $night->title]);
        }

        return $this->done(__('Movie night saved.'));
    }

    public function removeMovieNight(MovieNight $night): RedirectResponse
    {
        $night->delete();
        Audit::log('movie_night.deleted', null, ['title' => $night->title]);

        return $this->done(__('Movie night deleted.'));
    }

    public function challenges(Request $request): Response
    {
        $records = Challenge::orderByDesc('starts_at')->orderByDesc('id')->paginate(20)
            ->through(fn (Challenge $challenge) => $challenge->only(['id', 'title', 'note', 'metric', 'target']) + [
                'starts_at' => $challenge->starts_at->format('Y-m-d\TH:i'), 'ends_at' => $challenge->ends_at->format('Y-m-d\TH:i'),
                'startLabel' => $challenge->starts_at->translatedFormat('j M Y'), 'endLabel' => $challenge->ends_at->translatedFormat('j M Y'),
                'unit' => $challenge->unit(), 'url' => route('filament.admin.studio.challenges.save', $challenge),
                'resultsUrl' => route('filament.admin.studio.challenges.results', $challenge),
            ]);

        return $this->page($request, 'challenges', [
            'records' => $records, 'startDefault' => now()->startOfDay()->format('Y-m-d\TH:i'),
            'endDefault' => now()->addMonth()->endOfDay()->format('Y-m-d\TH:i'), 'saveUrl' => route('filament.admin.studio.challenges.save'),
        ]);
    }

    public function saveChallenge(Request $request, ?Challenge $challenge = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'metric' => ['required', Rule::in(Challenge::METRICS)],
            'target' => ['required', 'integer', 'between:1,10000'], 'note' => ['nullable', 'string', 'max:1000'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
        ]);
        $challenge ??= new Challenge;
        $challenge->fill($data)->save();

        return $this->done(__('Challenge saved.'));
    }

    public function results(Challenge $challenge, MemberHistory $history): JsonResponse
    {
        $rows = User::members()->whereNull('disabled_at')->lazyById()->map(fn (User $user) => [
            'id' => $user->id, 'name' => $user->name, 'progress' => $challenge->progress($history->yearPlays($user)),
        ])->filter(fn (array $row) => $row['progress'] > 0)->collect()->sortByDesc('progress');

        return response()->json([
            'done' => $rows->where('progress', '>=', $challenge->target)->count(),
            'rows' => $rows->take(15)->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function removeChallenge(Challenge $challenge): RedirectResponse
    {
        $challenge->delete();

        return $this->done(__('Challenge deleted.'));
    }

    private function page(Request $request, string $current, array $props): Response
    {
        /** @var User $admin */
        $admin = $request->user();

        return Inertia::render('AdminCommunity', StudioLayout::for($admin, $current) + $props + [
            'sections' => [
                ['key' => 'club-moderation', 'label' => __('Club posts'), 'url' => route('filament.admin.studio.club-posts')],
                ['key' => 'movie-nights', 'label' => __('Movie nights'), 'url' => route('filament.admin.studio.movie-nights')],
                ['key' => 'challenges', 'label' => __('Challenges'), 'url' => route('filament.admin.studio.challenges')],
            ],
        ]);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('notice', $message);

        return back(303);
    }
}
