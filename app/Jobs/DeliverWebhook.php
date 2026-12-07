<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Services\Webhooks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One try of one delivery; later tries come from clubarr:webhooks (every minute), per Webhooks::BACKOFF. */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue(QueueNames::DEFAULT);
    }

    public function handle(): void
    {
        $delivery = WebhookDelivery::query()->with('endpoint')->find($this->deliveryId);
        if ($delivery !== null && $delivery->next_attempt_at !== null && $delivery->next_attempt_at->lte(now())) {
            Webhooks::attempt($delivery);
        }
    }
}
