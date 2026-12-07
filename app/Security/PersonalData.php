<?php

namespace App\Security;

use App\Models\EnforcementAction;
use App\Models\KnownDevice;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What Clubarr keeps about a member, as one JSON file (members download
 * their own; admins with security.manage any member's), and forgetting the
 * security part of it. Removing a member deletes all of it (cascades).
 */
final class PersonalData
{
    /** @return array<string, mixed> */
    public static function export(User $user): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'profile' => $user->only(['id', 'name', 'email', 'created_at', 'last_login_at', 'last_seen_at', 'access_expires_at', 'disabled_at', 'max_streams', 'discord_username']),
            'server_accounts' => $user->serverAccounts()->with('mediaServer:id,name')->get()->map(fn ($a) => ['server' => $a->mediaServer->name ?? null, 'username' => $a->remote_username, 'status' => $a->status->value])->all(),
            'groups' => $user->groups()->pluck('name')->all(),
            'media_devices' => MemberDevice::query()->where('user_id', $user->id)->get(['name', 'client', 'platform', 'last_ip', 'last_country', 'trusted', 'blocked', 'plays', 'first_seen_at', 'last_seen_at'])->toArray(),
            'browsers' => KnownDevice::query()->where('user_id', $user->id)->get(['name', 'last_used_at', 'created_at'])->toArray(),
            'signed_in_sessions' => DB::table('sessions')->where('user_id', $user->id)->get(['ip_address', 'user_agent', 'last_activity'])->map(fn ($s) => (array) $s)->all(),
            'plays' => PlaySession::query()->where('user_id', $user->id)->orderByDesc('started_at')->limit(5000)
                ->get(['title', 'episode', 'library', 'client', 'device', 'platform', 'decision', 'ip', 'local', 'country', 'started_at', 'ended_at', 'watched_ms'])->toArray(),
            'security_events' => SecurityEvent::query()->where('user_id', $user->id)->get(['type', 'rule', 'severity', 'risk', 'status', 'title', 'count', 'first_seen_at', 'last_seen_at', 'note'])->toArray(),
            'enforcement' => EnforcementAction::query()->where('user_id', $user->id)->get(['action', 'status', 'reason', 'until', 'created_at', 'reverted_at'])->toArray(),
            'notes' => [
                'IP addresses are kept for the retention set by the club (Settings → Security), then cleared.',
                'Country is only stored when the club turned on local geolocation; no IP address is sent to any outside service for it.',
            ],
        ];
    }

    public static function forgetSecurityData(User $user): void
    {
        MemberDevice::query()->where('user_id', $user->id)->delete();
        PlaySession::query()->where('user_id', $user->id)->update(['ip' => null, 'country' => null, 'device_id' => null]);
        EnforcementAction::query()->where('user_id', $user->id)->where('status', '!=', EnforcementAction::AWAITING)
            ->whereNot(fn ($q) => $q->where('action', 'suspend')->where('status', EnforcementAction::DONE)->whereNull('reverted_at'))->delete();
        SecurityEvent::query()->where('user_id', $user->id)->whereDoesntHave('actions')->delete();
        $risk = Cache::get(SharingDetector::RISK_CACHE, []);
        unset($risk[$user->id]);
        Cache::put(SharingDetector::RISK_CACHE, $risk, now()->addDays(2));
    }
}
