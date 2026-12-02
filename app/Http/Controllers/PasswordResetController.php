<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PasswordResetLink;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PasswordResetController
{
    public function show(Request $request): Response
    {
        return Inertia::render('PasswordReset', [
            'storeUrl' => $request->url(),
            'loginUrl' => $request->is('admin/*') ? '/admin/login' : '/login',
            'resetting' => false,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $admin = $request->is('admin/*');
        $credentials = ['email' => $data['email'], 'disabled_at' => null] + ($admin ? ['is_admin' => true] : []);
        $route = $admin ? 'filament.admin.auth.password-reset.reset' : 'filament.app.auth.password-reset.reset';
        Password::sendResetLink($credentials, function (User $user, string $token) use ($route): void {
            $url = URL::temporarySignedRoute($route, now()->addMinutes((int) config('auth.passwords.users.expire')), [
                'email' => $user->email, 'token' => $token,
            ]);
            $user->notify(new PasswordResetLink($token, $url));
        });
        Inertia::flash('notice', __('If the address belongs to an eligible account, you will receive a reset link.'));

        return redirect($request->url());
    }

    public function edit(Request $request): Response
    {
        return Inertia::render('PasswordReset', [
            'storeUrl' => $request->fullUrl(),
            'loginUrl' => $request->is('admin/*') ? '/admin/login' : '/login',
            'resetting' => true,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()]]);
        $email = $request->query('email');
        $token = $request->query('token');
        abort_unless(is_string($email) && is_string($token), 403);

        $admin = $request->is('admin/*');
        $status = Password::reset(
            ['email' => $email, 'token' => $token, 'disabled_at' => null] + $data + ($admin ? ['is_admin' => true] : []),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            },
        );
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['password' => __($status)]);
        }

        return redirect($admin ? '/admin/login' : '/login')->with('signInNotice', __($status));
    }
}
