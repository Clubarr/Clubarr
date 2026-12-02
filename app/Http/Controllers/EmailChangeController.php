<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class EmailChangeController
{
    public function verify(Request $request, string $id, string $email): RedirectResponse
    {
        $email = $this->authorizedAddress($request, $id, $email);
        /** @var User $user */
        $user = $request->user();
        $available = $this->consume((string) $request->query('signature'));
        abort_unless($available, 403);
        if (User::whereKeyNot($user->id)->where('email', $email)->exists()) {
            return to_route('filament.app.auth.profile')->with('profileNotice', __('That change is no longer available.'));
        }
        $user->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        Audit::log('member.email_verified', $user, [], $user->id);

        return to_route('filament.app.auth.profile')->with('profileNotice', __('Your email address is verified.'));
    }

    public function block(Request $request, string $id, string $email): RedirectResponse
    {
        $this->authorizedAddress($request, $id, $email);
        $cancelled = $this->consume((string) $request->query('verificationSignature'));

        return to_route('filament.app.auth.profile')->with(
            'profileNotice',
            $cancelled ? __('The email change was cancelled.') : __('That change is no longer available.'),
        );
    }

    private function authorizedAddress(Request $request, string $id, string $encrypted): string
    {
        abort_unless((string) $request->user()?->getAuthIdentifier() === $id, 403);
        try {
            $email = decrypt($encrypted);
        } catch (DecryptException) {
            abort(403);
        }
        abort_unless(is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 403);

        return $email;
    }

    private function consume(string $signature): bool
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $signature) !== 1) {
            return false;
        }
        // Verify outstanding links issued by earlier releases using their original cache records.
        $key = 'filament:auth:email_change:verification:'.$signature;

        return (bool) Cache::lock($key.':lock', 60)->get(function () use ($key, $signature): bool {
            $pending = Cache::pull($key);
            $legacy = Cache::pull($signature);

            return $pending === true || $legacy === true;
        });
    }
}
