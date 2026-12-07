<?php

namespace App\Console\Commands;

use App\Models\WebhookDelivery;
use App\Services\Webhooks;
use Illuminate\Console\Command;

/** Every minute: tries again the webhook deliveries that are due (at most 50 a run), and forgets deliveries older than 30 days. */
class RetryWebhooks extends Command
{
    protected $signature = 'clubarr:webhooks';

    protected $description = 'Retry due webhook deliveries';

    public function handle(): int
    {
        WebhookDelivery::query()->with('endpoint')->where('status', WebhookDelivery::PENDING)->where('next_attempt_at', '<=', now()->subSeconds(30))
            ->orderBy('next_attempt_at')->limit(50)->get()->each(fn (WebhookDelivery $d) => Webhooks::attempt($d));
        WebhookDelivery::query()->where('created_at', '<', now()->subDays(30))->delete();

        return self::SUCCESS;
    }
}
