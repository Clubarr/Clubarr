<?php

namespace App\Security;

use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\Plugin;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\Sdk\Extensions;
use App\Services\SiteSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Rule-based signs of account sharing, from the plays Clubarr stored
 * (Phase 6). Each signal explains itself and adds points; the score is
 * 0–100. Imported history is not independent native observation evidence.
 * Built for the ways honest members look odd:
 * - plays on the server's own network (LAN, VPN to the server, CGNAT) never count;
 * - one household is one network (/24 for IPv4, /48 for IPv6), so a changing home IP is one place;
 * - trusted devices are not counted;
 * - countries come only from the optional local geolocation, and impossible
 *   travel needs two countries over 1,000 km apart (country centres are rough);
 * - a single signal never opens a case: it takes the threshold and two or more signals.
 * A sharing event is a suspicion for an admin to review. It never
 * suspends or revokes anyone by itself.
 */
final class SharingDetector
{
    public const RISK_CACHE = 'clubarr:security:risk';

    /** @return array<string, int> */
    public static function settings(): array
    {
        $defaults = ['threshold' => 60, 'networks_7d' => 5, 'devices_30d' => 6, 'country_changes_7d' => 3, 'travel_km' => 1000, 'travel_kmh' => 900, 'activity_factor' => 3, 'violations_14d' => 3];
        $saved = json_decode((string) app(SiteSettings::class)->get('security_sharing'), true);

        return array_map('intval', array_intersect_key(is_array($saved) ? $saved : [], $defaults) + $defaults);
    }

    /** @return array{members: int, events: int} */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();
        $events = 0;
        $risks = [];
        $users = User::query()->where('is_admin', false)->whereIn('id', PlaySession::query()->where('source', PlaySession::SOURCE_LIVE)->where('started_at', '>=', $now->copy()->subDays(30))->whereNotNull('user_id')->select('user_id'))->get();
        foreach ($users as $user) {
            $result = $this->score($user, $now);
            $risks[$user->id] = ['score' => $result['score'], 'signals' => $result['signals'], 'at' => $now->toIso8601String()];
            if ($result['score'] >= self::settings()['threshold'] && count($result['signals']) >= 2) {
                app(Enforcer::class)->event($user, 'sharing', 'sharing', null, null, __('Possible account sharing (risk :score)', ['score' => $result['score']]),
                    ['signals' => $result['signals'], 'score' => $result['score']], $now, $result['score'], $result['score'] >= 85 ? 'critical' : 'warning');
                $events++;
            }
        }
        Cache::put(self::RISK_CACHE, $risks, now()->addDays(2));

        return ['members' => $users->count(), 'events' => $events];
    }

    /** @return array{score: int, signals: list<array{key: string, label: string, points: int, why: string}>} */
    public static function risk(User $user): array
    {
        $cached = Cache::get(self::RISK_CACHE, [])[$user->id] ?? null;

        return is_array($cached) ? ['score' => (int) $cached['score'], 'signals' => (array) $cached['signals']] : ['score' => 0, 'signals' => []];
    }

    /** @return array{score: int, signals: list<array{key: string, label: string, points: int, why: string}>} */
    public function score(User $user, ?Carbon $now = null): array
    {
        $now ??= now();
        $s = self::settings();
        $plays = PlaySession::query()->where('user_id', $user->id)->where('source', PlaySession::SOURCE_LIVE)->where('started_at', '>=', $now->copy()->subDays(30))->orderBy('started_at')->get();
        $public = $plays->filter(fn (PlaySession $p) => $p->ip !== null && $p->local !== true)->values();
        $signals = [];
        $add = function (string $key, string $label, int $points, string $why) use (&$signals) {
            if ($points > 0) {
                $signals[] = ['key' => $key, 'label' => $label, 'points' => min(100, $points), 'why' => $why];
            }
        };

        // 1. Two places at once: overlapping plays from different public networks.
        $overlaps = $this->overlaps($public);
        $add('concurrent', __('Plays at the same time from different places'), min(40, 15 * $overlaps),
            __(':count times in 30 days two streams ran at once from different networks.', ['count' => $overlaps]));

        // 2. Many networks in a week (a phone on mobile data adds a few; a home's changing IP is one).
        $networks = $public->where('started_at', '>=', $now->copy()->subDays(7))->map(fn (PlaySession $p) => Network::household((string) $p->ip))->filter()->unique()->count();
        if ($networks > $s['networks_7d']) {
            $add('networks', __('Many different networks'), min(25, 10 + 5 * ($networks - $s['networks_7d'])), __(':count networks in 7 days (more than :limit).', ['count' => $networks, 'limit' => $s['networks_7d']]));
        }

        // 3. Many devices (trusted ones are not counted).
        $devices = MemberDevice::query()->where('user_id', $user->id)->where('trusted', false)->where('last_seen_at', '>=', $now->copy()->subDays(30))->count();
        if ($devices > $s['devices_30d']) {
            $add('devices', __('Many devices'), min(20, 10 + 3 * ($devices - $s['devices_30d'])), __(':count devices in 30 days (more than :limit), not counting trusted ones.', ['count' => $devices, 'limit' => $s['devices_30d']]));
        }

        // 4–5. Countries (only with geolocation on): frequent changes, and travel faster than a plane.
        $located = $public->filter(fn (PlaySession $p) => $p->country !== null)->values();
        $week = $located->where('started_at', '>=', $now->copy()->subDays(7))->values();
        $changes = 0;
        for ($i = 1; $i < $week->count(); $i++) {
            $changes += $week[$i]->country !== $week[$i - 1]->country ? 1 : 0;
        }
        if ($changes > $s['country_changes_7d']) {
            $add('countries', __('Frequent country changes'), min(20, 15 + 2 * ($changes - $s['country_changes_7d'])), __('The country changed :count times in 7 days (roughly located).', ['count' => $changes]));
        }
        $travels = [];
        for ($i = 1; $i < $located->count(); $i++) {
            [$a, $b] = [$located[$i - 1], $located[$i]];
            $km = $a->country === $b->country ? null : Geo::distanceKm((string) $a->country, (string) $b->country);
            $hours = max(0.25, ($b->started_at->getTimestamp() - ($a->ended_at ?? $a->last_seen_at)->getTimestamp()) / 3600);
            if ($km !== null && $km >= $s['travel_km'] && $km / $hours > $s['travel_kmh']) {
                $travels[] = $a->country.' → '.$b->country;
            }
        }
        $add('travel', __('Impossible travel'), min(35, 30 * count($travels)), __(':list, faster than a plane could fly (country-level, approximate).', ['list' => implode(', ', array_slice(array_unique($travels), 0, 3))]));

        // 6. Far more watching than this member's own normal.
        $lastWeek = $plays->where('started_at', '>=', $now->copy()->subDays(7))->sum('watched_ms') / 3_600_000;
        $before = $plays->where('started_at', '<', $now->copy()->subDays(7))->sum('watched_ms') / 3_600_000 / 3; // weekly average of the 3 weeks before
        if ($before > 0 && $lastWeek > 20 && $lastWeek > $s['activity_factor'] * $before) {
            $add('activity', __('Unusual amount of watching'), 10, __(':now hours this week, against about :usual a week before.', ['now' => (int) round($lastWeek), 'usual' => (int) round($before)]));
        }

        // 7. Rules broken again and again.
        $violations = SecurityEvent::query()->where('user_id', $user->id)->where('type', 'violation')->where('last_seen_at', '>=', $now->copy()->subDays(14))->sum('count');
        if ($violations >= $s['violations_14d']) {
            $add('violations', __('Repeated rule breaking'), min(20, 10 + 3 * ($violations - $s['violations_14d'])), __(':count policy violations in 14 days.', ['count' => $violations]));
        }

        // Signals plugins add.
        foreach (app(Extensions::class)->riskRules() as $key => $rule) {
            try {
                $found = ($rule['check'])($user, $plays);
            } catch (Throwable $e) {
                if (($plugin = Plugin::query()->find($rule['plugin'])) !== null) {
                    PluginManager::fail($plugin, $e, 'risk rule '.$key);
                }

                continue;
            }
            if (is_array($found) && (int) ($found['points'] ?? 0) > 0) {
                $add('plugin:'.$key, $rule['label'], (int) $found['points'], mb_substr((string) ($found['why'] ?? ''), 0, 200));
            }
        }

        return ['score' => min(100, array_sum(array_column($signals, 'points'))), 'signals' => $signals];
    }

    /** @param  Collection<int, PlaySession>  $plays  public plays, oldest first */
    private function overlaps(Collection $plays): int
    {
        $count = 0;
        $seen = [];
        foreach ($plays as $i => $a) {
            foreach ($plays->slice($i + 1) as $b) {
                if ($b->started_at->getTimestamp() >= ($a->ended_at ?? $a->last_seen_at)->getTimestamp()) {
                    break; // sorted by start: nothing later overlaps $a
                }
                $na = Network::household((string) $a->ip);
                $nb = Network::household((string) $b->ip);
                $pair = $a->id.'-'.$b->id;
                if ($na !== null && $nb !== null && $na !== $nb && ! isset($seen[$pair])) {
                    $seen[$pair] = true;
                    $count++;
                }
            }
        }

        return $count;
    }
}
