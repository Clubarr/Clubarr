<?php

namespace App\Jobs;

use App\Models\Newsletter;
use App\Models\User;
use App\Notifications\NewsletterMail;
use App\Services\Audit;
use App\Services\NewOnServers;
use App\Services\SiteMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sends a newsletter to the members who want it, on the queue. Sent once. */
class SendNewsletter implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $newsletterId) {}

    /** @return Builder<User> */
    public static function recipients(): Builder
    {
        return User::members()->where('newsletter', true)->whereNull('disabled_at')->whereNotNull('email');
    }

    /** Puts it on the queue once: only the call that moves it to "sending" sends it. */
    public static function start(Newsletter $newsletter): bool
    {
        if (Newsletter::whereKey($newsletter->id)->whereIn('status', ['draft', 'scheduled'])->update(['status' => 'sending']) !== 1) {
            return false;
        }
        self::dispatch($newsletter->id);

        return true;
    }

    public function handle(NewOnServers $new): void
    {
        $newsletter = Newsletter::find($this->newsletterId);
        if ($newsletter === null || $newsletter->status !== 'sending' || $newsletter->sent_at !== null) {
            return; // gone, or not put on the queue by start()
        }
        app(SiteMail::class)->apply();
        $sent = 0;
        self::recipients()->chunkById(100, function (iterable $users) use ($newsletter, $new, &$sent) {
            /** @var iterable<User> $users */
            foreach ($users as $user) {
                try {
                    $items = $newsletter->include_new ? array_slice($new->addedSince($user, now()->subMonth()), 0, 12) : [];
                    $user->notify(new NewsletterMail($newsletter, $items));
                    $sent++;
                } catch (Throwable $e) {
                    Log::info('Clubarr: newsletter '.$newsletter->id.' not mailed to user '.$user->id.': '.class_basename($e));
                }
            }
        });
        $newsletter->forceFill(['status' => 'sent', 'sent_at' => now(), 'recipients' => $sent])->save();
        Audit::log('newsletter.sent', $newsletter, ['recipients' => $sent], null);
    }
}
