<?php

namespace App\Notifications;

use App\Jobs\QueueNames;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use SensitiveParameter;

final class PasswordResetLink extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public function __construct(#[SensitiveParameter] string $token, private string $link)
    {
        parent::__construct($token);
        // Someone is waiting for this mail: never behind a message to every member.
        $this->onQueue(QueueNames::CRITICAL);
    }

    protected function resetUrl($notifiable): string
    {
        return $this->link;
    }
}
