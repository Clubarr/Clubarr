<?php

namespace App\Jobs;

use App\Commerce\Gateways\WebhookEvent;
use App\Commerce\Gateways\WebhookHandlers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Runs the handler for one stored webhook. Unknown types are kept as "ignored"; failures are recorded without the payload. */
final class ProcessCommerceWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $eventId)
    {
        $this->onQueue(QueueNames::CRITICAL);
    }

    public function handle(WebhookHandlers $handlers): void
    {
        $event = WebhookEvent::query()->find($this->eventId);
        if ($event === null || in_array($event->status, ['processed', 'ignored'], true)) {
            return;
        }
        $handler = $handlers->for($event->type);
        if ($handler === null) {
            $event->forceFill(['status' => 'ignored', 'processed_at' => now()])->save();

            return;
        }
        try {
            $handler($event);
            $event->forceFill(['status' => 'processed', 'processed_at' => now(), 'error' => null, 'attempts' => $event->attempts + 1])->save();
        } catch (Throwable $e) {
            $event->forceFill(['status' => 'failed', 'attempts' => $event->attempts + 1, 'error' => mb_substr(class_basename($e).': '.$e->getMessage(), 0, 500)])->save();
            report($e);
        }
    }
}
