<?php

namespace App\Notifications;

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
    }

    protected function resetUrl($notifiable): string
    {
        return $this->link;
    }
}
