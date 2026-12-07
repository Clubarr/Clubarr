<?php

namespace App\Security;

use App\MediaServers\Data\SessionData;
use App\Models\AccessPolicy;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\Plugin;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\Sdk\Extensions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Which access rules apply to a member, and which they break right now.
 *
 * A rule is set by the most specific enabled policy that covers the member
 * (member > membership > group > server > global); between policies at the
 * same level the higher priority wins, then the newer one. A policy that
 * exempts the member doesn't apply to them; admins are never evaluated.
 */
final class PolicyEngine
{
    /** @var Collection<int, AccessPolicy>|null */
    private ?Collection $policies = null;

    /** Timed (an access end date) or unlimited: the membership types Clubarr can tell apart from its data. */
    public static function membership(User $user): string
    {
        return $user->access_expires_at === null ? 'unlimited' : 'timed';
    }

    /** @return Collection<int, AccessPolicy> */
    public function policies(): Collection
    {
        return $this->policies ??= AccessPolicy::query()->where('enabled', true)->get();
    }

    public function forget(): void
    {
        $this->policies = null;
    }

    /**
     * The rules that apply on one server (or, with null, those not tied to a server).
     *
     * @return array{rules: array<string, array{value: mixed, policy: AccessPolicy}>, policies: list<AccessPolicy>}
     */
    public function effective(User $user, ?int $serverId = null): array
    {
        if ($user->is_admin) {
            return ['rules' => [], 'policies' => []];
        }
        $groups = $user->relationLoaded('groups') ? $user->groups->pluck('id')->all() : $user->groups()->pluck('member_groups.id')->all();
        $membership = self::membership($user);
        $applies = $this->policies()->filter(fn (AccessPolicy $p) => ! $p->exempts($user) && match ($p->scope) {
            'global' => true,
            'server' => $serverId !== null && $p->scope_id === $serverId,
            'group' => in_array($p->scope_id, $groups, true),
            'membership' => $p->scope_value === $membership,
            'member' => $p->scope_id === $user->id,
            default => false,
        })->sort(fn (AccessPolicy $a, AccessPolicy $b) => [AccessPolicy::SPECIFICITY[$b->scope], $b->priority, $b->id] <=> [AccessPolicy::SPECIFICITY[$a->scope], $a->priority, $a->id])->values();
        $rules = [];
        foreach ($applies as $policy) {
            foreach ((array) $policy->rules as $key => $value) {
                $rules[$key] ??= ['value' => $value, 'policy' => $policy];
            }
        }

        return ['rules' => $rules, 'policies' => $applies->all()];
    }

    /**
     * Rules the member breaks with what plays now.
     *
     * @param  Collection<int, PlaySession>  $sessions  their current playbacks (any server)
     * @return list<array{rule: string, policy: AccessPolicy, server_id: int|null, message: string, sessions: list<PlaySession>, value: mixed, limit: mixed}>
     */
    public function violations(User $user, Collection $sessions, ?Carbon $now = null): array
    {
        if ($user->is_admin || $sessions->isEmpty()) {
            return [];
        }
        $now ??= now();
        $found = [];
        $add = function (string $rule, array $applied, ?int $server, string $message, iterable $offending, mixed $value) use (&$found) {
            $offending = collect($offending)->values()->all();
            $key = $rule.'|'.$applied['policy']->id.'|'.$server;
            if ($offending !== [] && isset($found[$key])) {
                // Several playbacks break the same per-playback rule: keep them all (all are stopped or warned about).
                $found[$key]['sessions'] = collect([...$found[$key]['sessions'], ...$offending])->unique('id')->values()->all();
            } elseif ($offending !== []) {
                $found[$key] = ['rule' => $rule, 'policy' => $applied['policy'], 'server_id' => $server, 'message' => $message,
                    'sessions' => $offending, 'value' => $value, 'limit' => $applied['value']];
            }
        };
        $newestFirst = fn (Collection $c) => $c->sortByDesc(fn (PlaySession $s) => [$s->started_at->getTimestamp(), $s->id])->values();

        // Counts: across every server under rules not tied to one, and per server under a server's own policy.
        $scopes = [[null, $sessions]];
        foreach ($sessions->groupBy('media_server_id') as $serverId => $onServer) {
            $scopes[] = [(int) $serverId, $onServer];
        }
        foreach ($scopes as [$serverId, $group]) {
            $rules = $this->effective($user, $serverId)['rules'];
            foreach (['max_streams' => fn () => $group, 'max_transcodes' => fn () => $group->where('decision', SessionData::TRANSCODE)] as $rule => $pick) {
                $applied = $rules[$rule] ?? null;
                if ($applied === null || ($serverId !== null && $applied['policy']->scope !== 'server')) {
                    continue; // per server only when a server's own policy set it
                }
                $counted = $pick();
                if ($counted->count() > (int) $applied['value']) {
                    $add($rule, $applied, $serverId, __(':count at once, :limit allowed', ['count' => $counted->count(), 'limit' => $applied['value']]),
                        $newestFirst($counted)->take($counted->count() - (int) $applied['value']), $counted->count());
                }
            }
        }

        // Devices: distinct devices seen in 30 days (blocked ones are refused anyway).
        $deviceRule = $this->effective($user)['rules']['max_devices'] ?? null;
        if ($deviceRule !== null) {
            $devices = MemberDevice::query()->where('user_id', $user->id)->where('blocked', false)->where('last_seen_at', '>=', $now->copy()->subDays(30))->orderBy('first_seen_at')->get();
            if ($devices->count() > (int) $deviceRule['value']) {
                $over = $devices->slice((int) $deviceRule['value'])->pluck('device_key')->all();
                $add('max_devices', $deviceRule, null, __(':count devices in 30 days, :limit allowed', ['count' => $devices->count(), 'limit' => $deviceRule['value']]),
                    $sessions->filter(fn (PlaySession $s) => in_array(MemberDevice::keyFor($s->media_server_id, $s->device_id, $s->client, $s->device), $over, true)), $devices->count());
            }
        }

        // Each playback on its own.
        foreach ($sessions as $session) {
            $rules = $this->effective($user, $session->media_server_id)['rules'];
            $check = function (string $rule, bool $broken, string $message) use ($rules, $add, $session) {
                if ($broken && isset($rules[$rule])) {
                    $add($rule, $rules[$rule], $session->media_server_id, $message, [$session], null);
                }
            };
            $value = fn (string $rule) => $rules[$rule]['value'] ?? null;
            $check('servers', $value('servers') !== null && ! in_array($session->media_server_id, (array) $value('servers'), true), __('Plays on a server they may not use'));
            $check('libraries', $value('libraries') !== null && $session->library !== null && ! in_array(mb_strtolower($session->library), array_map('mb_strtolower', (array) $value('libraries')), true),
                __('Plays from the library ":library"', ['library' => $session->library]));
            $public = $session->ip !== null && $session->local !== true;
            $check('ip_allow', $public && $value('ip_allow') !== null && ! Network::inAny($session->ip, (array) $value('ip_allow')), __('Plays from a network that is not allowed'));
            $check('ip_deny', $session->ip !== null && $value('ip_deny') !== null && Network::inAny($session->ip, (array) $value('ip_deny')), __('Plays from a blocked network'));
            $check('countries_allow', $session->country !== null && $value('countries_allow') !== null && ! in_array($session->country, (array) $value('countries_allow'), true),
                __('Plays from :country', ['country' => $session->country]));
            $check('countries_deny', $session->country !== null && $value('countries_deny') !== null && in_array($session->country, (array) $value('countries_deny'), true),
                __('Plays from :country', ['country' => $session->country]));
            $check('hours', $value('hours') !== null && ! self::withinHours((array) $value('hours'), $now), __('Plays outside the allowed times'));
            $check('transcode', $value('transcode') === false && $session->decision === SessionData::TRANSCODE, __('Transcodes, which is not allowed'));
            $check('direct_stream', $value('direct_stream') === false && $session->decision === SessionData::DIRECT_STREAM, __('Direct Stream, which is not allowed'));
            $check('max_height', $value('max_height') !== null && $session->height !== null && $session->height > (int) $value('max_height'),
                __(':height lines, :limit allowed', ['height' => $session->height, 'limit' => $value('max_height')]));
            $check('max_bitrate_kbps', $value('max_bitrate_kbps') !== null && $session->bitrate_kbps !== null && $session->bitrate_kbps > (int) $value('max_bitrate_kbps'),
                __(':bitrate kbps, :limit allowed', ['bitrate' => $session->bitrate_kbps, 'limit' => $value('max_bitrate_kbps')]));
        }

        // Rules plugins add: their check gets the member, the playbacks and the policy's value.
        foreach (app(Extensions::class)->accessRules() as $key => $rule) {
            $applied = $this->effective($user)['rules'][$key] ?? null;
            if ($applied === null) {
                continue;
            }
            try {
                $message = ($rule['check'])($user, $sessions->map(fn (PlaySession $s) => $s->only(['id', 'media_server_id', 'ip', 'country', 'device_id', 'client', 'device', 'decision', 'height', 'bitrate_kbps', 'library']))->all(), $applied['value']);
            } catch (Throwable $e) {
                PluginManager::fail(Plugin::query()->findOrFail($rule['plugin']), $e, 'access rule '.$key);

                continue;
            }
            if (is_string($message) && $message !== '') {
                $add($key, $applied, null, mb_substr($message, 0, 200), $sessions, null);
            }
        }

        return array_values($found);
    }

    /** @param  array{days?: list<int>, from?: string, to?: string, tz?: string}  $hours */
    public static function withinHours(array $hours, Carbon $now): bool
    {
        // In the club's time zone (or the rule's own), not the server's UTC.
        $tz = (string) ($hours['tz'] ?? config('clubarr.timezone', 'UTC'));
        $now = $now->copy()->setTimezone(in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC');
        $minute = (int) $now->format('G') * 60 + (int) $now->format('i');
        [$fh, $fm] = array_map('intval', explode(':', (string) ($hours['from'] ?? '00:00')));
        [$th, $tm] = array_map('intval', explode(':', (string) ($hours['to'] ?? '23:59')));
        $from = $fh * 60 + $fm;
        $to = $th * 60 + $tm;
        $day = (int) $now->format('w');
        if ($from <= $to) {
            return in_array($day, (array) ($hours['days'] ?? []), true) && $minute >= $from && $minute <= $to;
        }

        // Over midnight (e.g. 18:00–02:00): after midnight it belongs to the day it started.
        return ($minute >= $from && in_array($day, (array) ($hours['days'] ?? []), true))
            || ($minute <= $to && in_array(($day + 6) % 7, (array) ($hours['days'] ?? []), true));
    }
}
