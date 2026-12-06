<?php

namespace App\Jobs;

use App\Models\Newsletter;
use App\Models\User;
use App\Notifications\NewsletterMail;
use App\Services\Audit;
use App\Services\NewOnServers;
use App\Services\SendLease;
use App\Services\SiteMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a newsletter to the members who want it, on the queue. Sent once: it
 * remembers the last member sent to (SendLease) and, stopped by a restart,
 * goes on from there (clubarr:resume-sends).
 */
class SendNewsletter implements ShouldQueue
{
    use Queueable;

    /** A try that finds the send held by another, or finished, just stops. */
    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public int $newsletterId)
    {
        $this->onQueue(QueueNames::BULK);
    }

    /** @return Builder<User> */
    public static function recipients(): Builder
    {
        return User::members()->where('newsletter', true)->whereNull('disabled_at')->whereNotNull('email');
    }

    /** Puts it on the queue once: only the call that moves it to "sending" sends it. */
    public static function start(Newsletter $newsletter): bool
    {
        if (Newsletter::whereKey($newsletter->id)->whereIn('status', ['draft', 'scheduled'])
            ->update(['status' => 'sending', 'recipients' => 0, 'send_cursor' => null, 'send_owner' => null, 'send_lease_until' => null]) !== 1) {
            return false;
        }
        self::dispatch($newsletter->id);

        return true;
    }

    public function handle(NewOnServers $new): void
    {
        $newsletter = Newsletter::find($this->newsletterId);
        if ($newsletter === null || $newsletter->status !== 'sending' || $newsletter->sent_at !== null) {
            return; // gone, finished, or not put on the queue by start()
        }
        $token = SendLease::claim($newsletter);
        if ($token === null) {
            return; // another worker is sending it
        }
        app(SiteMail::class)->apply();
        $lost = false;
        self::recipients()->where('users.id', '>', (int) $newsletter->send_cursor)
            ->chunkById(100, function (iterable $users) use ($newsletter, $new, $token, &$lost) {
                /** @var iterable<User> $users */
                foreach ($users as $user) {
                    $sent = 0;
                    try {
                        $items = $newsletter->include_new ? array_slice($new->addedSince($user, now()->subMonth()), 0, 12) : [];
                        $user->notify(new NewsletterMail($newsletter, $items));
                        $sent = 1;
                    } catch (Throwable $e) {
                        Log::info('Clubarr: newsletter '.$newsletter->id.' not mailed to user '.$user->id.': '.class_basename($e));
                    }
                    if (! SendLease::advance($newsletter, $token, $user->id, ['recipients' => $sent])) {
                        $lost = true;

                        return false;
                    }
                }
            });
        if (! $lost && SendLease::finish($newsletter, $token, ['status' => 'sent', 'sent_at' => now()])) {
            Audit::log('newsletter.sent', $newsletter, ['recipients' => (int) $newsletter->fresh()?->recipients], null);
        }
    }
}
