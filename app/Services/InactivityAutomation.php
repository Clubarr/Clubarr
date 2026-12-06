<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Support\MemberNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

final class InactivityAutomation
{
    public function __construct(private InactivityActivity $activity, private AccessManager $access, private MemberAdmin $admin, private SiteSettings $settings) {}

    /** @return array{days: int, warning: int, activity: string} */
    public function rules(?MediaServer $server): array
    {
        $rules = $server->inactivity_rules ?? [];
        $days = $rules['days'] ?? (int) $this->settings->get('inactive_days');

        return [
            'days' => $days,
            'warning' => min($days, $rules['warning'] ?? (int) $this->settings->get('inactivity_warning_days')),
            'activity' => $rules['activity'] ?? (string) $this->settings->get('inactivity_signal'),
        ];
    }

    public function mode(): string
    {
        return (string) $this->settings->get('inactivity_mode');
    }

    public function perServer(): bool
    {
        return $this->settings->get('inactivity_scope') === 'server';
    }

    /** @return iterable<array{member: User, account: ?ServerAccount, result: array{state: string, last: ?int, due: ?int}}> */
    public function assessments(): iterable
    {
        foreach (User::members()->whereNull('disabled_at')->whereHas('serverAccounts', fn ($query) => $query->where('status', AccountStatus::Active))
            ->with(['serverAccounts.mediaServer', 'extraUsers.mediaServer', 'groups'])->lazyById(100) as $member) {
            $targets = $this->perServer() ? $member->serverAccounts->where('status', AccountStatus::Active) : [null];
            foreach ($targets as $account) {
                yield ['member' => $member, 'account' => $account, 'result' => $this->assess($member, $account)];
            }
        }
    }

    /** @return array{state: string, last: ?int, due: ?int} */
    public function assess(User $member, ?ServerAccount $account): array
    {
        $rules = $this->rules($account?->mediaServer);
        $result = ['last' => null, 'due' => null];
        if ($rules['days'] === 0 || $member->disabled_at !== null || $member->hasAccessExpired()
            || ($account === null ? ! $member->serverAccounts->contains('status', AccountStatus::Active) : $account->status !== AccountStatus::Active)) {
            return ['state' => 'off'] + $result;
        }
        if ($member->inactivity_exempt || $member->groups->contains(fn (MemberGroup $group) => $group->inactivity_exempt)
            || $member->inactivity_grace_until?->isFuture() || $account?->inactivity_grace_until?->isFuture()) {
            return ['state' => 'protected'] + $result;
        }
        $now = now();
        $start = max($member->created_at->timestamp, $account->created_at->timestamp ?? 0);
        if ($rules['activity'] !== 'playback') {
            $start = max($start, $member->last_login_at->timestamp ?? 0, $member->last_portal_activity_at->timestamp ?? 0);
        }
        if ($rules['activity'] === 'any' && $account === null) {
            $start = max($start, $member->last_seen_at->timestamp ?? 0);
        }
        $window = $now->copy()->subDays($rules['days'])->timestamp;
        $warning = ($account ?? $member)->inactive_warned_at;
        $warningCutoff = $now->copy()->subDays($rules['days'] - $rules['warning'])->timestamp;
        if ($start > $warningCutoff) {
            return ['state' => 'active', 'last' => $start, 'due' => null];
        }
        $observed = $this->activity->latest($member, $window, $account?->media_server_id, $rules['activity']);
        if ($observed === null) {
            return ['state' => 'unverified'] + $result;
        }

        $last = max($start, $observed);
        if ($last > $warningCutoff || ($warning !== null && $last >= $warning->timestamp)) {
            return ['state' => 'active', 'last' => $last, 'due' => null];
        }
        $due = max(Carbon::createFromTimestamp($last)->addDays($rules['days'])->timestamp,
            ($warning ?? $now)->copy()->addDays($rules['warning'])->timestamp);

        return ['state' => $warning === null ? 'warn' : ($due <= $now->timestamp ? 'pause' : 'warned'), 'last' => $last, 'due' => $due];
    }

    /** @return array{warned: int, paused: int} */
    public function run(): array
    {
        $counts = ['warned' => 0, 'paused' => 0];
        if ($this->mode() === 'preview' || (! $this->perServer() && $this->rules(null)['days'] === 0)) {
            return $counts;
        }

        // Failed remote updates keep holding their seats. Retry globally paused members.
        User::members()->whereNotNull('inactive_paused_at')->whereNotNull('disabled_at')
            ->eachById(fn (User $member) => $this->access->disableAll($member, 'inactivity'));
        foreach ($this->assessments() as ['member' => $member, 'account' => $account, 'result' => $result]) {
            $target = $account ?? $member;
            if ($result['state'] === 'active' && $target->inactive_warned_at !== null) {
                $target->forceFill(['inactive_warned_at' => null])->saveQuietly();
            } elseif ($result['state'] === 'warn') {
                $target->forceFill(['inactive_warned_at' => now()])->saveQuietly();
                MemberRequests::tell($member, fn () => __('Access inactivity warning'), fn () => __('Your access to :target is due to pause from :date. Use the activity allowed by your club to keep your place.', [
                    'target' => $account?->mediaServer->name ?? __('the club'), 'date' => Carbon::createFromTimestamp($result['due'])->format('j M Y, H:i T'),
                ]), MemberNotifications::MEMBERSHIP);
                $counts['warned']++;
            } elseif ($result['state'] === 'pause' && $this->mode() === 'automatic' && $this->pause($member, $account)) {
                $counts['paused']++;
            }
        }

        return $counts;
    }

    public function pause(User $member, ?ServerAccount $account): bool
    {
        return Cache::lock('clubarr:inactivity:'.$member->id, 120)->get(function () use ($member, $account) {
            $member->refresh();
            // refresh() loads only the first level again; the servers are needed for every account below.
            $member->loadMissing(['serverAccounts.mediaServer', 'extraUsers.mediaServer']);
            $account?->refresh();
            if ($this->mode() === 'preview' || $this->perServer() !== ($account !== null) || $this->assess($member, $account)['state'] !== 'pause') {
                return false;
            }
            $failed = $account === null ? $this->admin->disable($member, inactivity: true) : $this->access->pauseForInactivity($account);
            $paused = $account === null || $account->fresh()?->status === AccountStatus::Disabled;
            Audit::log($paused ? 'member.paused_inactive' : 'member.inactivity_pause_failed', $member, [
                'server' => $account?->mediaServer->name, 'failed' => count($failed),
            ]);
            if ($paused) {
                MemberRequests::tell($member, fn () => __('Your access is paused'), fn () => __('Your access to :target was paused after inactivity. You can ask for access again on the waiting list.', ['target' => $account?->mediaServer->name ?? __('the club')]), MemberNotifications::MEMBERSHIP);
            }

            return $paused;
        }) === true;
    }
}
