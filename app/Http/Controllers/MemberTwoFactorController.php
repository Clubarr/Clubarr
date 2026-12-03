<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PragmaRX\Google2FA\Google2FA;

final class MemberTwoFactorController
{
    private const PENDING = 'clubarr.two_factor_setup';

    public function adminSetup(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_admin && $user->disabled_at === null, 403);

        return to_route('filament.app.auth.profile', ['security' => 'required']);
    }

    public function start(Request $request, Google2FA $totp): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        /** @var User $user */
        $user = $request->user();
        abort_if(filled($user->app_authentication_secret), 409);
        $secret = $totp->generateSecretKey(16);
        $request->session()->put(self::PENDING, ['id' => $user->id, 'secret' => $secret, 'passwordStamp' => hash('sha256', $user->getAuthPassword()), 'until' => now()->addMinutes(5)->timestamp]);
        Inertia::flash('twoFactorSetup', [
            'secret' => $secret,
            'uri' => $totp->getQRCodeUrl((string) app(SiteSettings::class)->get('site_name'), $user->email, $secret),
        ]);

        return to_route('filament.app.auth.profile');
    }

    public function enable(Request $request, TwoFactor $authentication): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/D']]);
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || $pending['id'] !== $user->id || $pending['until'] <= now()->timestamp || filled($user->app_authentication_secret)
            || ! hash_equals($pending['passwordStamp'], hash('sha256', $user->getAuthPassword()))) {
            throw ValidationException::withMessages(['code' => __('Start two-factor setup again.')]);
        }
        if (! $authentication->verify($pending['secret'], $data['code'])) {
            throw ValidationException::withMessages(['code' => __('That code was not accepted.')]);
        }
        $codes = DB::transaction(function () use ($user, $pending, $authentication) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if(filled($locked->app_authentication_secret), 409);
            $locked->saveAppAuthenticationSecret($pending['secret']);

            return $authentication->replaceRecoveryCodes($locked);
        });
        $request->session()->forget(self::PENDING);
        Audit::log('member.two_factor_enabled', $user, [], $user->id);
        Inertia::flash('recoveryCodes', $codes);

        return to_route('filament.app.auth.profile');
    }

    public function disable(Request $request, TwoFactor $authentication): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->is_admin && app(SiteSettings::class)->get('admin_2fa_required') !== '0', 403);
        $data = $request->validate(['password' => ['required', 'current_password'], 'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D']]);
        $secret = $user->app_authentication_secret;
        if (blank($secret) || ! $authentication->verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('That code was not accepted.')]);
        }
        DB::transaction(function () use ($secret, $user): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->app_authentication_secret === $secret, 409);
            $locked->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
        });
        Audit::log('member.two_factor_disabled', $user, [], $user->id);
        Inertia::flash('notice', __('Two-factor sign-in disabled.'));

        return to_route('filament.app.auth.profile');
    }

    public function recover(Request $request, TwoFactor $authentication): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        /** @var User $user */
        $user = $request->user();
        abort_if(blank($user->app_authentication_secret), 403);
        $codes = DB::transaction(function () use ($authentication, $user): array {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if(blank($locked->app_authentication_secret), 403);

            return $authentication->replaceRecoveryCodes($locked);
        });
        Audit::log('member.two_factor_recovery_changed', $user, [], $user->id);
        Inertia::flash('recoveryCodes', $codes);

        return to_route('filament.app.auth.profile');
    }
}
