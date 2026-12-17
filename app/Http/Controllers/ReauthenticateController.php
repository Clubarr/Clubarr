<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireRecentAuthentication;
use App\Services\Audit;
use App\Services\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Confirms the signed-in staff member again (password, or the 2FA code when they use 2FA). */
final class ReauthenticateController
{
    public function __invoke(Request $request, TwoFactor $twoFactor): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['password' => ['nullable', 'string', 'max:500'], 'code' => ['nullable', 'string', 'max:64']]);
        $key = 'clubarr:reauthenticate:'.$user->id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429);
        RateLimiter::hit($key, 60);

        // The factor follows the account's enrolment: with 2FA only the code counts, never the password alone.
        $twoFactorUser = $user->app_authentication_secret !== null;
        $ok = $twoFactorUser
            ? ($data['code'] ?? '') !== '' && $twoFactor->verify($user->app_authentication_secret, $data['code'])
            : ($data['password'] ?? '') !== '' && Hash::check($data['password'], $user->password);
        if (! $ok) {
            Audit::log('security.reauthentication_failed');
            throw ValidationException::withMessages([$twoFactorUser ? 'code' : 'password' => __('That was not accepted.')]);
        }
        RateLimiter::clear($key);
        $request->session()->put(RequireRecentAuthentication::SESSION_KEY, now()->getTimestamp());

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
