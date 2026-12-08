<?php

namespace App\Console\Commands;

use App\Models\MediaRequest;
use App\Services\DirectRequests;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CheckMediaRequests extends Command
{
    protected $signature = 'clubarr:check-requests';

    protected $description = 'Send queued media requests and check their availability and deadlines';

    public function handle(DirectRequests $requests): int
    {
        $due = MediaRequest::query()->where('arr_title_id', '>', 0)->whereIn('type', ['movie', 'tv'])->where('next_check_at', '<=', now())->whereIn('status', [...MediaRequest::ACTIVE, ...MediaRequest::AWAITING_PLAYBACK])
            ->orderBy('next_check_at')->orderBy('id')->limit(25)->pluck('id');

        foreach ($due as $id) {
            Cache::lock('clubarr:media-request:'.$id, 180)->get(function () use ($id, $requests): void {
                $request = MediaRequest::query()->where('arr_title_id', '>', 0)->whereIn('type', ['movie', 'tv'])->where('next_check_at', '<=', now())->whereIn('status', [...MediaRequest::ACTIVE, ...MediaRequest::AWAITING_PLAYBACK])
                    ->with(['mediaServer', 'user'])->find($id);
                if ($request !== null) {
                    $requests->check($request);
                }
            });
        }

        return self::SUCCESS;
    }
}
