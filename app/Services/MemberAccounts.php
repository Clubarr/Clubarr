<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PasswordResetLink;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Members an admin makes (by importing a server user): they choose their own password by mail. */
class MemberAccounts
{
    public function create(string $name, string $email): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => Str::password(40)]);
        $user->save();
        $this->sendPasswordLink($user);

        return $user;
    }

    public function sendPasswordLink(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $url = URL::temporarySignedRoute('filament.app.auth.password-reset.reset', now()->addMinutes((int) config('auth.passwords.users.expire')), ['email' => $user->email, 'token' => $token]);
        $user->notify(new PasswordResetLink($token, $url));
    }
}
