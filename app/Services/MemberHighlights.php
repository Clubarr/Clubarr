<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\MovieNight;
use App\Models\User;
use Illuminate\Support\Carbon;
use Throwable;

final class MemberHighlights
{
    public function __construct(private MemberHistory $history, private Watching $watching, private NewOnServers $new) {}

    public function for(User $member, bool $hasAccounts): array
    {
        return [
            'activity' => array_map(fn (array $item) => [
                'text' => $item['text'], 'url' => $item['url'], 'when' => $item['when']?->diffForHumans(short: true),
            ], app(ActivityFeed::class)->for($member)),
            'rows' => $hasAccounts ? $this->posterRows($member) : [],
            'stats' => $hasAccounts ? $this->fetch(fn () => $this->history->stats($member)) : null,
            'requests' => $member->seerr_access ? $member->mediaRequests()->latest()->limit(4)->get(['id', 'title', 'created_at']) : [],
        ] + $this->eventsFor($member);
    }

    /** Event data without loading personal recommendations or statistics. */
    public function eventsFor(User $member): array
    {
        $going = $member->movieNights()->pluck('movie_nights.id')->all();
        $challenges = Challenge::running();
        $plays = $challenges->isNotEmpty() ? $this->fetch(fn () => $this->history->yearPlays($member)) ?? [] : [];

        return [
            'events' => MovieNight::upcomingFor($member)->map(fn (MovieNight $night) => [
                'id' => $night->id, 'title' => $night->title, 'date' => $night->starts_at->translatedFormat('l j F, H:i'),
                'server' => $night->mediaServer?->name, 'note' => $night->note, 'coming' => in_array($night->id, $going, true),
                'count' => (int) $night->attendees_count, 'url' => route('filament.app.studio.access.attendance', $night),
            ]),
            'challenges' => $challenges->map(fn (Challenge $challenge) => [
                'id' => $challenge->id, 'title' => $challenge->title, 'note' => $challenge->note,
                'date' => $challenge->ends_at->translatedFormat('j F'), 'progress' => $challenge->progress($plays),
                'target' => $challenge->target, 'unit' => $challenge->unit(),
            ]),
        ];
    }

    /** Personal recommendations belong in Discover, not in access management. */
    public function recommendations(User $member): array
    {
        return $member->hasActiveAccess() ? $this->posterRows($member, true) : [];
    }

    private function posterRows(User $member, bool $recommendationsOnly = false): array
    {
        $rows = $this->fetch(fn () => $this->watching->posterRows($member)) ?? [];
        $new = $recommendationsOnly ? [] : ($this->fetch(fn () => $this->new->forMember($member)) ?: ($rows['new'] ?? []));
        $resume = $recommendationsOnly ? [] : ($rows['continue'] ?? []);
        if (! $recommendationsOnly && $resume === [] && ! $this->watching->enabled()) {
            $resume = $this->fetch(fn () => $this->history->resume($member)) ?? [];
        }

        $groups = $recommendationsOnly ? [] : [
            ['title' => __('New on the server'), 'items' => $new],
            ['title' => __('Continue watching'), 'items' => $resume],
        ];
        $groups[] = ['title' => __('Popular now'), 'items' => $rows['popular'] ?? []];
        $because = $this->fetch(fn () => $this->history->because($member));
        if ($because !== null) {
            $groups[] = ['title' => __('Because you watched :title', ['title' => $because['title']]), 'items' => $because['items']];
        }
        foreach ($groups as &$group) {
            $group['items'] = array_map(fn (array $item) => [
                'title' => $item['title'], 'detail' => $item['year'] ?? null, 'progress' => $item['percent'] ?? null,
                'poster' => route(isset($item['server']) ? 'filament.app.server-poster' : 'filament.app.poster', ['key' => $item['key']]),
            ], $group['items']);
        }
        unset($group);

        if (! $recommendationsOnly && $member->hasActiveAccess()) {
            $groups[] = ['title' => __('Coming soon'), 'items' => array_map(fn (array $item) => [
                'title' => $item['title'], 'detail' => $item['detail'].' · '.Carbon::parse($item['date'])->translatedFormat('j M'),
                'poster' => $item['tmdb'] ? route('filament.app.tmdb', ['file' => $item['tmdb']]) : null,
            ], $this->fetch(fn () => app(ComingSoon::class)->items()) ?? [])];
        }

        return array_values(array_filter($groups, fn (array $group) => $group['items'] !== []));
    }

    private function fetch(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return null;
        }
    }
}
