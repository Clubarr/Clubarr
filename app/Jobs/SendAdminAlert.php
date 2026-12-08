<?php

namespace App\Jobs;

use App\Models\AlertDelivery;
use App\Services\AlertChannels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Sends one alert to one channel. Addresses and tokens are read when sent, never queued. */
class SendAdminAlert implements ShouldQueue
{
    use Queueable;

    /** Tried again on failure, waiting longer each time, so a channel down for minutes still gets it. */
    public int $tries = 4;

    /** @var list<int> seconds before the 2nd, 3rd and 4th try */
    public array $backoff = [30, 120, 600];

    public ?string $deliveryId = null;

    public function __construct(public string $text, public string $channel = 'discord')
    {
        $this->deliveryId = (string) Str::uuid();
        $this->onQueue(QueueNames::CRITICAL);
    }

    public function handle(): void
    {
        $id = $this->deliveryId ??= (string) Str::uuid();
        $lock = Cache::lock('clubarr:alert-delivery:'.$id, 120);
        if (! $lock->get()) {
            $this->release(15);

            return;
        }
        try {
            $row = AlertDelivery::query()->firstOrCreate(['id' => $id], ['channel' => $this->channel, 'status' => 'attempting', 'attempts' => 0]);
            if (in_array($row->status, ['accepted', 'skipped'], true)) {
                return;
            }
            if (! in_array($this->channel, AlertChannels::configured(), true)) {
                $row->update(['status' => 'skipped']);

                return;
            }
            $row->update(['status' => 'attempting', 'attempts' => $row->attempts + 1]);
            try {
                AlertChannels::send($this->channel, $this->text);
            } catch (RuntimeException $e) {
                $row->update(['status' => 'retrying']);
                Log::warning('Clubarr: admin alert not sent: '.$e->getMessage());

                throw $e;
            }
            $row->update(['status' => 'accepted']);
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $error): void
    {
        if ($this->deliveryId !== null) {
            AlertDelivery::query()->whereKey($this->deliveryId)->whereNotIn('status', ['accepted', 'skipped'])->update(['status' => 'failed']);
        }
    }
}
