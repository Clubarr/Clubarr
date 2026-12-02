<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\WebPush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Wakes a member's devices so they fetch their new message. */
class SendPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $userId) {}

    public function handle(WebPush $push): void
    {
        $user = User::find($this->userId);
        if ($user !== null) {
            $push->wake($user);
        }
    }
}
