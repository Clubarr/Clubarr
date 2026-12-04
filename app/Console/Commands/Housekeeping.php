<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\InactivityActivity;
use App\Services\MemberAdmin;
use App\Services\MemberRequests;
use App\Services\Retention;
use App\Services\SiteSettings;
use Illuminate\Console\Command;

/**
 * Daily, when turned on under Settings → Automation:
 * - inactive members (nothing watched for the set days) get a mail a week
 *   before, then are paused, which frees their seat;
 * - users on the servers are deleted the set days after access ended (the
 *   Clubarr account stays, so a new invitation can bring them back);
 * - old data is removed as set (see Retention).
 */
class Housekeeping extends Command
{
    public const WARN_DAYS = 7;

    protected $signature = 'clubarr:housekeeping';

    protected $description = 'Pause inactive members and clean up after ended access';

    public function handle(InactivityActivity $activity, MemberAdmin $admin, AccessManager $access): int
    {
        $settings = app(SiteSettings::class);
        $inactive = (int) $settings->get('inactive_days');
        if ($inactive > 0) {
            $now = now();
            $warningDays = min(self::WARN_DAYS, $inactive);
            $cutoff = $now->copy()->subDays($inactive);
            $warnBefore = $now->copy()->subDays($inactive - $warningDays)->getTimestamp();
            $paused = $warned = 0;
            User::members()->whereNotNull('inactive_paused_at')->whereNotNull('disabled_at')
                ->each(fn (User $user) => $access->disableAll($user, 'inactivity'));
            User::members()->whereNull('disabled_at')->with(['serverAccounts.mediaServer', 'extraUsers.mediaServer'])
                ->eachById(function (User $user) use ($activity, $admin, $inactive, $warningDays, $cutoff, $warnBefore, $now, &$paused, &$warned) {
                    if ($user->hasAccessExpired() || ! $user->serverAccounts->contains('status', AccountStatus::Active)
                        || $this->lastKnownActivity($user) > $warnBefore) {
                        return;
                    }
                    $lastMediaActivity = $activity->latest($user, $cutoff->getTimestamp());
                    $current = $user->fresh();
                    if ($lastMediaActivity === null || $current === null || $current->disabled_at !== null || $current->hasAccessExpired()) {
                        return;
                    }
                    $last = max($this->lastKnownActivity($current), $lastMediaActivity);
                    if ($last > $warnBefore || ($current->inactive_warned_at !== null && $last >= $current->inactive_warned_at->getTimestamp())) {
                        $current->forceFill(['inactive_warned_at' => null])->saveQuietly();

                        return;
                    }
                    if ($current->inactive_warned_at === null) {
                        $current->forceFill(['inactive_warned_at' => $now])->saveQuietly();
                        MemberRequests::tell($current, __('We miss you'), __('Your access will pause after :idle days without activity and at least :warning days after this notice. Watch something or use Clubarr to keep your place.', ['idle' => $inactive, 'warning' => $warningDays]));
                        $warned++;
                    } elseif ($last <= $cutoff->getTimestamp() && $current->inactive_warned_at->lte($now->copy()->subDays($warningDays))) {
                        $failed = $admin->disable($current, inactivity: true);
                        Audit::log('member.paused_inactive', $current, ['days' => $inactive, 'failed' => count($failed)], null);
                        MemberRequests::tell($current, __('Your access is paused'), __('Your access was paused after :days days without activity. Ask the club to restore it.', ['days' => $inactive]));
                        $paused++;
                    }
                });
            $this->info("Inactive: warned {$warned}, paused {$paused}.");
        }

        $cleanup = (int) $settings->get('cleanup_days');
        if ($cleanup > 0) {
            $removed = 0;
            User::members()->whereNotNull('access_expires_at')->where('access_expires_at', '<', now()->subDays($cleanup))
                ->whereHas('serverAccounts')->each(function (User $user) use ($access, &$removed) {
                    if ($access->removeAll($user) === []) {
                        Audit::log('member.cleaned_up', $user, [], null);
                        $removed++;
                    }
                });
            $this->info("Cleaned up {$removed}.");
        }

        $cleaned = app(Retention::class)->run();
        if ($cleaned !== []) {
            $this->info('Old data removed: '.json_encode($cleaned).'.');
        }

        return self::SUCCESS;
    }

    private function lastKnownActivity(User $user): int
    {
        return max(
            $user->created_at->getTimestamp(),
            $user->last_seen_at?->getTimestamp() ?? 0,
            $user->last_login_at?->getTimestamp() ?? 0,
            $user->last_portal_activity_at?->getTimestamp() ?? 0,
        );
    }
}
