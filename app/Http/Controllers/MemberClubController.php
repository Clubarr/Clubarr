<?php

namespace App\Http\Controllers;

use App\Models\ClubPost;
use App\Models\User;
use App\Models\Wish;
use App\Services\ActivityFeed;
use App\Services\Club;
use App\Services\MemberHighlights;
use App\Services\NewOnServers;
use App\Services\SiteSettings;
use App\Services\Wishes;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class MemberClubController
{
    public function show(Request $request, Club $club, ActivityFeed $feed, NewOnServers $new): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $tab = match ($request->query('tab')) {
            'events' => app(SiteSettings::class)->get('portal_community_events') !== '0' ? 'events' : 'activity',
            'news' => app(SiteSettings::class)->get('portal_community_news') !== '0' ? 'news' : 'activity',
            default => 'activity',
        };
        $items = $feed->for($viewer, 20);
        $posters = $viewer->hasActiveAccess() ? collect($new->forMember($viewer))
            ->unique(fn (array $title) => mb_strtolower($title['title']).'|'.$title['year'])->take(6)->values()->all() : [];
        $posts = Club::postsEnabled()
            ? ClubPost::query()->visible()->whereNull('parent_id')->with(['author', 'comments.author'])->latest('id')->limit(40)->get()
            : collect();
        $reactions = [
            'post' => $club->reactions('post', $posts->pluck('id')->all(), $viewer),
            'message' => $club->reactions('message', $this->ids($items, 'message'), $viewer),
            'wish' => $club->reactions('wish', $this->ids($items, 'wish_added'), $viewer),
        ];
        $votes = $viewer->belongsToMany(Wish::class, 'wish_votes')->pluck('wishes.id')->all();
        $entries = $posts->map(fn (ClubPost $post) => $this->postData($post, $viewer) + [
            'kind' => 'post', 'key' => 'post-'.$post->id, 'anchor' => 'post-'.$post->id,
            'reactions' => (object) ($reactions['post'][$post->id] ?? []), 'reactionUrl' => $this->reactionUrl('post', $post->id),
            'comments' => $post->comments->map(fn (ClubPost $comment) => $this->postData($comment, $viewer)),
            'commentUrl' => route('filament.app.studio.club.comment', $post),
        ])->all();
        foreach ($items as $index => $item) {
            if ($posters !== [] && $item['kind'] === 'new_titles') {
                continue;
            }
            $type = match ($item['kind']) {
                'message' => 'message', 'wish_added' => 'wish', default => null,
            };
            $entries[] = [
                'key' => 'activity-'.$index, 'kind' => $item['kind'], 'title' => $item['text'],
                'anchor' => match ($item['kind']) {
                    'message' => 'message-'.$item['id'], 'new_titles' => 'club-library', default => null,
                },
                'body' => $item['body'], 'url' => $type === 'message' ? null : $item['url'], 'poster' => $item['poster'] ?? null,
                'date' => $item['when']?->diffForHumans(), 'when' => $item['when']?->getTimestamp() ?? PHP_INT_MAX,
                'reactions' => (object) ($type !== null ? ($reactions[$type][$item['id']] ?? []) : []),
                'reactionUrl' => $type !== null ? $this->reactionUrl($type, (int) $item['id']) : null,
                'voteUrl' => $item['kind'] === 'wish_new' ? route('filament.app.studio.club.vote', $item['id']) : null,
                'voted' => in_array($item['id'], $votes, true),
            ];
        }
        usort($entries, fn (array $a, array $b) => $b['when'] <=> $a['when']);

        return Inertia::render('MemberClub', StudioLayout::for($viewer, 'club') + [
            'entries' => $entries, 'canWrite' => Club::canWrite($viewer),
            'communityTab' => $tab,
            'communityEvents' => $tab === 'events' ? app(MemberHighlights::class)->eventsFor($viewer) : null,
            'posters' => array_map(fn (array $item) => $item + [
                'image' => route('filament.app.server-poster', $item['key']),
                'find' => route('filament.app.studio.find', ['q' => $item['title']]),
            ], $posters),
            'postsEnabled' => Club::postsEnabled(),
            'adminLinks' => $viewer->is_admin ? array_filter([
                ['name' => __('Moderate posts'), 'url' => route('filament.admin.studio.club-posts')],
                ['name' => __('Manage movie nights'), 'url' => route('filament.admin.studio.movie-nights')],
                ['name' => __('Post an announcement'), 'url' => route('filament.admin.studio.announcements.create')],
                AdminRole::can($viewer, Permission::SETTINGS) ? ['name' => __('Club settings'), 'url' => route('filament.admin.studio.settings', ['tab' => 'members'])] : null,
            ]) : [],
            'emojis' => Club::EMOJIS, 'storeUrl' => route('filament.app.studio.club.store'),
        ]);
    }

    public function store(Request $request, Club $club): RedirectResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        abort_unless(Club::canWrite($viewer), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $club->post($viewer, $data['body']);

        return $this->back();
    }

    public function comment(Request $request, int $post, Club $club): RedirectResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        abort_unless(Club::canWrite($viewer), 403);
        $parent = ClubPost::query()->visible()->whereNull('parent_id')->findOrFail($post);
        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);
        $club->post($viewer, $data['body'], $parent);

        return $this->back();
    }

    public function delete(Request $request, ClubPost $post, Club $club): RedirectResponse
    {
        abort_unless(Club::postsEnabled(), 404);
        /** @var User $viewer */
        $viewer = $request->user();
        abort_unless($club->delete($post, $viewer), 403);

        return $this->back();
    }

    public function reportPost(Request $request, int $post, Club $club): RedirectResponse
    {
        abort_unless(Club::postsEnabled(), 404);
        /** @var User $viewer */
        $viewer = $request->user();
        $entry = ClubPost::query()->visible()->findOrFail($post);
        abort_if($entry->user_id === $viewer->id, 403);
        $club->report($entry, $viewer);
        Inertia::flash('notice', __('Thanks, the admins will look at it.'));

        return $this->back();
    }

    public function react(Request $request, string $type, int $subject, Club $club, ActivityFeed $feed): RedirectResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $data = $request->validate(['emoji' => ['required', Rule::in(Club::EMOJIS)]]);
        $visible = match ($type) {
            'post' => Club::postsEnabled() && ClubPost::query()->visible()->whereNull('parent_id')->whereKey($subject)->exists(),
            'message', 'wish' => in_array($subject, $this->ids($feed->for($viewer, 20), $type === 'message' ? 'message' : 'wish_added'), true),
            default => false,
        };
        abort_unless($visible, 404);
        $club->react($viewer, $type, $subject, $data['emoji']);

        return $request->input('community_tab') === 'news' ? to_route('filament.app.studio.club', ['tab' => 'news']) : $this->back();
    }

    public function vote(Request $request, Wish $wish, Wishes $wishes): RedirectResponse
    {
        abort_unless(Wishes::enabled(), 403);
        /** @var User $viewer */
        $viewer = $request->user();
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $wishes->vote($wish, $viewer, $data['on']);

        return $this->back();
    }

    private function postData(ClubPost $post, User $viewer): array
    {
        return [
            'id' => $post->id, 'author' => $post->author->name ?? __('Someone who left'),
            'admin' => (bool) $post->author?->is_admin, 'body' => $post->body,
            'date' => $post->created_at?->diffForHumans(), 'when' => $post->created_at?->getTimestamp() ?? 0,
            'deleteUrl' => $post->user_id === $viewer->id || $viewer->is_admin ? route('filament.app.studio.club.delete', $post) : null,
            'reportUrl' => $post->user_id !== $viewer->id ? route('filament.app.studio.club.report', $post) : null,
        ];
    }

    /** @return list<int> */
    private function ids(array $items, string $kind): array
    {
        return array_values(array_map(fn (array $item) => (int) $item['id'], array_filter($items, fn (array $item) => $item['kind'] === $kind)));
    }

    private function reactionUrl(string $type, int $id): string
    {
        return route('filament.app.studio.club.react', ['type' => $type, 'subject' => $id]);
    }

    private function back(): RedirectResponse
    {
        return to_route('filament.app.studio.club');
    }
}
