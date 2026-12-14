<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Maintenance;
use App\Models\User;
use App\Models\Wish;
use App\Support\CatalogPoster;
use Carbon\CarbonInterface;
use Throwable;

/**
 * What happened lately, for "In the club" and the club page. Never who
 * watched what, and no other member's name: wishes, messages to them,
 * maintenance on their servers, and counts. (Members' own posts are in the
 * club, with their name: they chose to write them.)
 */
class ActivityFeed
{
    /**
     * @return list<array{kind: string, id: int|null, icon: string, text: string, body: string|null, url: string|null, when: CarbonInterface|null, poster?: ?string}>
     *                                                                                                                                                                newest first
     */
    public function for(User $member, int $limit = 8): array
    {
        $servers = $member->serverAccounts()->pluck('media_server_id')->all();
        $items = [];
        $week = now()->subWeek();
        $item = fn (string $kind, ?int $id, string $icon, string $text, ?CarbonInterface $when, ?string $url = null, ?string $body = null) => compact('kind', 'id', 'icon', 'text', 'body', 'url', 'when');

        if (Wishes::enabled()) {
            foreach (Wish::where('status', 'added')->where('decided_at', '>', now()->subDays(14))->latest('decided_at')->limit(4)->get() as $wish) {
                $items[] = $item('wish_added', $wish->id, 'heroicon-o-star', (string) __(':title was wished for and is on the server now', ['title' => $wish->title]), $wish->decided_at, route('filament.app.studio.wishes').'#wish-'.$wish->id)
                    + ['poster' => CatalogPoster::url($wish->catalog['poster'] ?? null)];
            }
            foreach (Wish::where('status', 'open')->where('created_at', '>', $week)->latest()->limit(3)->get() as $wish) {
                $items[] = $item('wish_new', $wish->id, 'heroicon-o-hand-thumb-up', (string) trans_choice('New wish: :title (:count vote)|New wish: :title (:count votes)', $wish->votes, ['title' => $wish->title]), $wish->created_at, route('filament.app.studio.wishes').'#wish-'.$wish->id)
                    + ['poster' => CatalogPoster::url($wish->catalog['poster'] ?? null)];
            }
        }
        foreach (Announcement::whereNotNull('sent_at')->where('sent_at', '>', now()->subDays(14))->where('sent_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('media_server_id')->orWhereIn('media_server_id', $servers))->latest('sent_at')->limit(3)->get() as $message) {
            $items[] = $item('message', $message->id, 'heroicon-o-megaphone', (string) __('Message: :title', ['title' => $message->title]), $message->sent_at,
                route('filament.app.studio.club').'#message-'.$message->id, $message->body);
        }
        foreach (Maintenance::upcoming()->filter(fn (Maintenance $m) => $m->media_server_id === null || in_array($m->media_server_id, $servers, true)) as $planned) {
            $items[] = $item('maintenance', $planned->id, 'heroicon-o-wrench-screwdriver', (string) __('Planned maintenance: :when', ['when' => $planned->describe()]), $planned->created_at,
                app(SiteSettings::class)->get('status_page') === '1' ? route('status') : null);
        }
        try {
            $new = count(app(NewOnServers::class)->addedSince($member, $week));
        } catch (Throwable) {
            $new = 0;
        }
        if ($new > 0) {
            $items[] = $item('new_titles', null, 'heroicon-o-film', (string) trans_choice(':count new title on your servers this week|:count new titles on your servers this week', $new), null, route('filament.app.studio.club').'#club-library');
        }
        $joined = User::members()->where('created_at', '>', $week)->where('id', '!=', $member->id)->count();
        if ($joined > 0) {
            $items[] = $item('new_members', null, 'heroicon-o-user-plus', (string) trans_choice(':count new member this week|:count new members this week', $joined), null);
        }

        usort($items, fn ($a, $b) => ($b['when']?->getTimestamp() ?? PHP_INT_MAX) <=> ($a['when']?->getTimestamp() ?? PHP_INT_MAX));

        return array_slice($items, 0, $limit);
    }
}
