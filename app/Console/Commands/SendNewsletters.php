<?php

namespace App\Console\Commands;

use App\Jobs\SendNewsletter;
use App\Models\Newsletter;
use App\Services\SiteSettings;
use Illuminate\Console\Command;

/** Newsletters whose time has come go on the queue. */
class SendNewsletters extends Command
{
    protected $signature = 'clubarr:newsletters';

    protected $description = 'Send scheduled newsletters';

    public function handle(): int
    {
        if (app(SiteSettings::class)->get('mail_enabled') !== '1') {
            return self::SUCCESS;
        }
        Newsletter::where('status', 'scheduled')->where('send_at', '<=', now())->get()
            ->each(fn (Newsletter $newsletter) => SendNewsletter::start($newsletter));

        return self::SUCCESS;
    }
}
