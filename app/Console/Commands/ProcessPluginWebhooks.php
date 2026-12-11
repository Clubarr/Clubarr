<?php

namespace App\Console\Commands;

use App\Plugins\WebhookInboxWorker;
use Illuminate\Console\Command;

final class ProcessPluginWebhooks extends Command
{
    protected $signature = 'clubarr:plugin-webhooks';

    protected $description = 'Process durable verified plugin webhook receipts';

    public function handle(WebhookInboxWorker $worker): int
    {
        $worker->run();

        return self::SUCCESS;
    }
}
