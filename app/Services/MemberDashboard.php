<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\ExtensionRequest;
use App\Models\ServerAccount;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The member home (Phase 4): how the membership stands, what needs doing,
 * and what is new or coming. Only data Clubarr has: a part whose source is
 * not set up, or does not answer, is empty and the page leaves it out.
 * Words are the page's (t() in Vue); this gives keys, tones and values.
 */
class MemberDashboard
{
    /** Days before the end when the home page starts to say so (the same window as asking for more time). */
    public const ENDING_DAYS = MemberRequests::ASK_DAYS_BEFORE;

    public function __construct(private MemberHistory $history, private NewOnServers $new, private ComingSoon $coming) {}

    /**
     * @param  Collection<int, ServerAccount>  $accounts  the member's accounts with mediaServer loaded
     * @return array{state: string, expires: ?string, daysLeft: ?int, servers: int, canAskForTime: bool, extensionPending: bool, pausedUntil: ?string}
     */
    public function membership(User $member, Collection $accounts): array
    {
        $expires = $member->access_expires_at;
        $days = $expires === null ? null : (int) now()->startOfDay()->diffInDays($expires->copy()->startOfDay());
        $active = $accounts->filter(fn (ServerAccount $account) => $account->status === AccountStatus::Active && $account->mediaServer->is_enabled)->count();
        $state = match (true) {
            $member->hasAccessExpired() => 'expired',
            $member->self_paused_at !== null => 'paused',
            $accounts->isEmpty() => 'none',
            $expires === null => 'unlimited',
            $days <= self::ENDING_DAYS => 'ending',
            default => 'active',
        };

        return [
            'state' => $state,
            'expires' => $expires?->translatedFormat('j F Y'),
            'daysLeft' => $days === null ? null : max(0, $days),
            'servers' => $active,
            'canAskForTime' => MemberRequests::canAskForTime($member),
            'extensionPending' => ExtensionRequest::where('user_id', $member->id)->where('status', 'pending')->exists(),
            'pausedUntil' => $member->self_pause_until?->translatedFormat('j F Y'),
        ];
    }

    /**
     * What needs the member's attention, most urgent first.
     *
     * @param  Collection<int, ServerAccount>  $accounts
     * @param  array{state: string, daysLeft: ?int, canAskForTime: bool, extensionPending: bool, pausedUntil: ?string}  $membership
     * @return list<array{key: string, tone: string, params: array<string, string|int>, action: ?array{kind: string, url: string}}>
     */
    public function warnings(User $member, Collection $accounts, array $membership): array
    {
        $access = route('filament.app.studio.access');
        $help = route('filament.app.studio.help');
        $askOrHelp = $membership['canAskForTime'] ? ['kind' => 'ask_time', 'url' => $access.'#extension'] : ['kind' => 'help', 'url' => $help];
        $warnings = [];
        $add = function (string $key, string $tone, array $params = [], ?array $action = null) use (&$warnings): void {
            $warnings[] = ['key' => $key, 'tone' => $tone, 'params' => $params, 'action' => $action];
        };

        // Already asked for more time: say it is waiting, rather than asking again.
        $waiting = $membership['extensionPending'] && in_array($membership['state'], ['expired', 'ending'], true);
        match ($waiting ? 'waiting' : $membership['state']) {
            'waiting' => $add('extension_pending', 'info'),
            'expired' => $add('expired', 'fail', [], $askOrHelp),
            'ending' => $add('ending', 'warn', ['days' => (int) $membership['daysLeft']], $askOrHelp),
            'paused' => $add('paused', 'info', ['date' => (string) $membership['pausedUntil']], ['kind' => 'account', 'url' => route('filament.app.auth.profile')]),
            'none' => $add('no_servers', 'info', [], ['kind' => 'help', 'url' => $help]),
            default => null,
        };
        if ($membership['state'] !== 'expired') {
            foreach ($accounts as $account) {
                if (! $account->mediaServer->is_enabled) {
                    $add('unavailable', 'info', ['server' => $account->mediaServer->name]);
                } elseif ($account->status === AccountStatus::Pending) {
                    $add('setup', 'warn', ['server' => $account->mediaServer->name], ['kind' => 'setup', 'url' => $access.'#server-'.$account->id]);
                }
            }
        }

        return $warnings;
    }

    /** @return array{hours7: float, hours30: float, minutes7: int, minutes30: int, plays30: int, top: ?string}|null watch time, when a watch source is set up */
    public function stats(User $member): ?array
    {
        return $this->quietly(fn () => $this->history->stats($member));
    }

    /** @return array{fresh: list<array{key: string, title: string, year: ?int, server: string, poster: string}>, resume: list<array{key: string, title: string, year: ?int, server: string, percent: int, watch: string, poster: string}>, recent: list<array{key: string, title: string, year: ?int, server: string, watch: string, poster: string}>} */
    public function browse(User $member): array
    {
        if (! $member->hasActiveAccess()) {
            return ['fresh' => [], 'resume' => [], 'recent' => []];
        }

        return [
            'fresh' => $this->fresh($member),
            'resume' => $this->quietly(fn () => $this->history->resume($member, 12)) ?? [],
            'recent' => $this->quietly(fn () => $this->history->recentlyWatched($member)) ?? [],
        ];
    }

    /** @return list<array{key: string, title: string, year: ?int, server: string, poster: string}> new on the member's servers */
    public function fresh(User $member): array
    {
        if (! $member->hasActiveAccess()) {
            return [];
        }

        return array_map(fn (array $item) => [
            'key' => $item['key'], 'title' => $item['title'], 'year' => $item['year'] ?? null, 'server' => $item['server'],
            'poster' => route('filament.app.server-poster', ['key' => $item['key']]),
        ], array_slice($this->quietly(fn () => $this->new->forMember($member)) ?? [], 0, 12));
    }

    /** @return list<array{title: string, detail: string, date: string, poster: ?string}> due in the next two weeks (Sonarr/Radarr) */
    public function upcoming(User $member): array
    {
        if (! ComingSoon::enabled() || ! $member->hasActiveAccess()) {
            return [];
        }

        return array_map(fn (array $item) => [
            'title' => $item['title'], 'detail' => $item['detail'],
            'date' => Carbon::parse($item['date'])->translatedFormat('j M'),
            'poster' => $item['tmdb'] !== null ? route('filament.app.tmdb', ['file' => $item['tmdb']]) : null,
        ], array_slice($this->quietly(fn () => $this->coming->items()) ?? [], 0, 12));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $read
     * @return T|null
     */
    private function quietly(callable $read): mixed
    {
        try {
            return $read();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
