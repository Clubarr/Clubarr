<?php

namespace App\Console\Commands;

use App\Commerce\Subscriptions\RenewalReminders;
use Illuminate\Console\Command;

final class SendRenewalReminders extends Command
{
    protected $signature = 'clubarr:commerce-renewal-reminders';

    protected $description = 'Queue the due subscription renewal reminders (R5); the commerce outbox sends them.';

    public function handle(RenewalReminders $reminders): int
    {
        $this->info($reminders->queueDue().' reminder(s) queued.');

        return self::SUCCESS;
    }
}
