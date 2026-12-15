<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Models\MovieNight;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\AccessEnded;
use App\Notifications\AccessEndingSoon;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\DiscordSync;
use App\Services\MemberInbox;
use App\Services\MemberRequests;
use App\Services\SelfService;
use App\Services\SiteSettings;
use App\Services\WebPush;
use App\Support\InLocale;
use App\Support\MemberNotifications;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Hourly: warns members whose access ends soon, pauses the users of those
 * whose access has ended, and picks up Silo links and Plex shares that were
 * taken.
 */
class CheckAccess extends Command
{
    protected $signature = 'clubarr:check-access';

    protected $description = 'Warn about and end expired access; pick up taken Silo links and Plex shares';

    public function handle(AccessManager $access, DiscordSync $discord): int
    {
        $managed = DB::table('access_member_states')->select('user_id')->where('authority', '!=', 'legacy');
        $warnDays = (int) config('clubarr.expiry_warning_days');
        User::members()->whereNotIn('users.id', $managed)->whereNull('disabled_at')->whereNull('expiry_warned_at')->whereNotNull('access_expires_at')
            ->whereBetween('access_expires_at', [now(), now()->addDays($warnDays)])
            ->each(function (User $user) use ($discord) {
                if (MemberNotifications::wants($user, MemberNotifications::MEMBERSHIP, 'mail')) {
                    $this->send($user, new AccessEndingSoon);
                }
                $this->tellElsewhere($user, $discord, fn () => __('Your access ends soon'), fn () => __('Your access to :site ends on :date. Want to keep watching? Ask the person who invited you.',
                    ['site' => app(SiteSettings::class)->get('site_name'), 'date' => $user->access_expires_at?->translatedFormat(__('j F Y'))]));
                $user->forceFill(['expiry_warned_at' => now()])->saveQuietly();
            });

        // Movie nights starting within two hours: a reminder to those coming.
        MovieNight::with('attendees')->where('reminded', false)->whereBetween('starts_at', [now(), now()->addHours(2)])->each(function (MovieNight $night) {
            $night->forceFill(['reminded' => true])->save();
            foreach ($night->attendees as $member) {
                MemberRequests::tell($member, fn () => __('Movie night soon: :title', ['title' => $night->title]), fn () => __('It starts :time.', ['time' => $night->starts_at->translatedFormat(__('l j F, H:i'))]).($night->note ? "\n\n".$night->note : ''), MemberNotifications::OPERATIONS);
            }
        });

        // Members who paused themselves come back when their pause is over.
        User::members()->whereNotIn('users.id', $managed)->whereNotNull('self_paused_at')->where('self_pause_until', '<=', now())
            ->each(fn (User $user) => app(SelfService::class)->resume($user));

        $ended = 0;
        User::members()->whereNotIn('users.id', $managed)->whereNotNull('access_expires_at')->where('access_expires_at', '<=', now())
            ->whereHas('serverAccounts', fn ($q) => $q->where('status', AccountStatus::Active))
            ->each(function (User $user) use ($access, $discord, &$ended) {
                $failed = $access->disableAll($user, 'access ended');
                Audit::log('member.access_ended', $user, $failed !== [] ? ['failed' => $failed] : []);
                if ($failed === []) {
                    if (MemberNotifications::wants($user, MemberNotifications::MEMBERSHIP, 'mail')) {
                        $this->send($user, new AccessEnded);
                    }
                    $this->tellElsewhere($user, $discord, fn () => __('Your access has ended'), fn () => __('Your access to :site has ended', ['site' => app(SiteSettings::class)->get('site_name')]).'.');
                }
                $ended++;
            });

        ServerAccount::with('mediaServer')->where('status', AccountStatus::Pending)->where('created_at', '>=', now()->subDays(30))
            ->each(fn (ServerAccount $account) => $access->refreshPending($account));

        // Discord roles follow access (also after changes made elsewhere).
        User::members()->whereNotNull('discord_id')->each(fn (User $user) => $discord->sync($user));

        // For Checks: the scheduler runs.
        Cache::forever('clubarr:heartbeat', now()->getTimestamp());
        $this->info('Access checked; '.$ended.' ended.');

        return self::SUCCESS;
    }

    /**
     * The membership message by Discord and push, as the member chose, in their own language
     * (the mail goes as a notification, which follows their language by itself).
     *
     * @param  Closure(): string  $subject
     * @param  Closure(): string  $text
     */
    private function tellElsewhere(User $user, DiscordSync $discord, Closure $subject, Closure $text): void
    {
        [$subject, $text] = InLocale::run($user->preferredLocale(), fn () => [$subject(), $text()]);
        MemberInbox::record($user, MemberNotifications::MEMBERSHIP, $subject, $text);
        if (MemberNotifications::wants($user, MemberNotifications::MEMBERSHIP, 'discord')) {
            $discord->tell($user, $text);
        }
        if (MemberNotifications::wants($user, MemberNotifications::MEMBERSHIP, 'push')) {
            app(WebPush::class)->tell($user, $subject, $text);
        }
    }

    private function send(User $user, object $notification): void
    {
        try {
            $user->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
