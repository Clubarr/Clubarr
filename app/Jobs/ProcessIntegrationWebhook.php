<?php

namespace App\Jobs;

use App\Models\MediaRequest;
use App\Services\Audit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Only verified local checks may change request state; a notification can bring one forward. */
final class ProcessIntegrationWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public string $provider, public string $event, public ?int $titleId)
    {
        $this->onQueue(QueueNames::DEFAULT);
    }

    public function handle(): void
    {
        if ($this->event === 'Download' && $this->titleId !== null && $this->titleId > 0 && in_array($this->provider, ['sonarr', 'radarr'], true)) {
            $type = $this->provider === 'sonarr' ? 'tv' : 'movie';
            $ids = MediaRequest::query()->where('type', $type)->where('arr_title_id', $this->titleId)
                ->whereIn('status', ['processing', 'partial'])->whereNotNull('media_server_id')->where('next_check_at', '>', now())
                ->orderBy('next_check_at')->orderBy('id')->limit(25)->pluck('id');
            foreach ($ids as $id) {
                // Same per-request lock as the scheduled checker. A busy row can wait for normal polling.
                Cache::lock('clubarr:media-request:'.$id, 180)->get(function () use ($id, $type): void {
                    MediaRequest::query()->whereKey($id)->where('type', $type)->where('arr_title_id', $this->titleId)
                        ->whereIn('status', ['processing', 'partial'])->whereNotNull('media_server_id')->where('next_check_at', '>', now())
                        ->update(['next_check_at' => now()]);
                });
            }
        }

        // An explicitly separate event with no external actor or subject, usable by existing workflows.
        Audit::log('integration.webhook_received', null, ['provider' => $this->provider, 'event' => $this->event, 'title_id' => $this->titleId]);
    }
}
