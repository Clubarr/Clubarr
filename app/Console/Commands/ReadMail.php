<?php

namespace App\Console\Commands;

use App\Services\MailInbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Answers to ticket mails, from the mailbox in Mail settings (when on). */
class ReadMail extends Command
{
    protected $signature = 'clubarr:read-mail';

    protected $description = 'Read answers to ticket mails';

    public function handle(MailInbox $inbox): int
    {
        try {
            $this->info('Added '.$inbox->check().'.');
        } catch (RuntimeException $e) {
            Log::warning('Clubarr: the mailbox could not be read: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
