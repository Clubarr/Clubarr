<?php

namespace App\Jobs;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\MemberMessage;
use App\Services\DiscordSync;
use App\Services\SendLease;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use App\Support\MemberNotifications;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a message to its members by mail and/or Discord, on the queue (it can
 * be many). It remembers the last member sent to (SendLease): stopped by a
 * restart, it goes on from there (clubarr:resume-sends), never from the start.
 */
class SendAnnouncement implements ShouldQueue
{
    use Queueable;

    /** A try that finds the send held by another, or finished, just stops. */
    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public int $announcementId)
    {
        $this->onQueue(QueueNames::BULK);
    }

    public function handle(DiscordSync $discord): void
    {
        $announcement = Announcement::find($this->announcementId);
        if ($announcement === null || $announcement->finished_at !== null) {
            return; // gone, or already sent
        }
        if ($announcement->sent_at === null) {
            $announcement->forceFill(['sent_at' => now()])->save(); // started
        }
        $token = SendLease::claim($announcement);
        if ($token === null) {
            return; // another worker is sending it
        }
        $mail = $announcement->by_mail && app(SiteSettings::class)->get('mail_enabled') === '1';
        if ($mail) {
            app(SiteMail::class)->apply();
        }
        $lost = false;
        $announcement->recipients()->where('users.id', '>', (int) $announcement->send_cursor)
            ->chunkById(100, function (iterable $users) use ($announcement, $token, $mail, $discord, &$lost) {
                /** @var iterable<User> $users */
                foreach ($users as $user) {
                    $mailed = $discorded = 0;
                    if ($mail && MemberNotifications::wants($user, MemberNotifications::SYSTEM, 'mail')) {
                        try {
                            $user->notify(new MemberMessage($announcement));
                            $mailed = 1;
                        } catch (Throwable $e) {
                            Log::info('Clubarr: message '.$announcement->id.' not mailed to user '.$user->id.': '.class_basename($e));
                        }
                    }
                    if ($announcement->by_discord && $user->discord_id !== null && $discord->enabled() && MemberNotifications::wants($user, MemberNotifications::SYSTEM, 'discord')) {
                        $discord->tell($user, '**'.$announcement->title."**\n".$announcement->body);
                        $discorded = 1;
                    }
                    if (! SendLease::advance($announcement, $token, $user->id, ['mailed' => $mailed, 'discorded' => $discorded])) {
                        $lost = true;

                        return false;
                    }
                }
            });
        if (! $lost) {
            SendLease::finish($announcement, $token, ['finished_at' => now()]);
        }
    }
}
