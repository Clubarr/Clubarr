<?php

namespace App\Http\Controllers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\Applications;
use App\Services\LoginGuard;
use App\Services\SingleSignOn;
use App\Services\TwoFactor;
use App\Services\Waitlist;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class SignInController implements HasMiddleware
{
    private const PENDING = 'clubarr.sign_in';

    public static function middleware(): array
    {
        return [new Middleware(HandleInertiaRequests::class, only: ['show'])];
    }

    public function show(Request $request): Response|RedirectResponse
    {
        $admin = $request->is('admin/*');
        if (Auth::check()) {
            return redirect()->intended($admin ? '/admin' : '/');
        }
        $challenge = $this->pendingUser($request, $admin) !== null;

        return Inertia::render('SignIn', [
            'admin' => $admin,
            'challenge' => $challenge,
            'storeUrl' => url($admin ? '/admin/login' : '/login'),
            'verifyUrl' => url($admin ? '/admin/login/verify' : '/login/verify'),
            'cancelUrl' => url($admin ? '/admin/login/cancel' : '/login/cancel'),
            'resetUrl' => route($admin ? 'filament.admin.auth.password-reset.request' : 'filament.app.auth.password-reset.request'),
            'returnAccessUrl' => ! $admin && Waitlist::enabled() ? route('filament.app.waitlist', ['return' => 1]) : null,
            'applyUrl' => ! $admin && Applications::enabled() ? route('filament.app.apply') : null,
            'sso' => SingleSignOn::enabled() ? ['url' => route('filament.app.sso.redirect'), 'label' => SingleSignOn::label()] : null,
            'error' => $request->session()->get('signInError'),
            'notice' => $request->session()->get('signInNotice'),
        ]);
    }

    public function store(Request $request, Timebox $timebox): HttpResponse
    {
        $admin = $request->is('admin/*');
        $request->session()->forget(self::PENDING);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:1024'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $email = $data['email'];
        if (($seconds = LoginGuard::lockedFor($email)) !== null) {
            throw ValidationException::withMessages(['email' => __('Too many failed sign-ins for this account. Please try again in :minutes minutes.', ['minutes' => (int) ceil($seconds / 60)])]);
        }

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $provider = $guard->getProvider();
        $credentials = ['email' => $email, 'password' => $data['password']];
        $user = $timebox->call(function (Timebox $timer) use ($provider, $credentials, $email, $admin): User {
            $user = $provider->retrieveByCredentials($credentials);
            if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials) || ! $this->allowed($user, $admin)) {
                LoginGuard::failed($email, $user instanceof User ? $user : null);
                throw ValidationException::withMessages(['email' => __('auth.failed')]);
            }
            $timer->returnEarly();

            return $user;
        }, (int) config('auth.timebox_duration', 200_000));

        if (config('hashing.rehash_on_login', true)) {
            $provider->rehashPasswordIfRequired($user, $credentials);
        }
        $remember = (bool) ($data['remember'] ?? false);
        if (blank($user->app_authentication_secret)) {
            return $this->finish($request, $user, $admin, $remember);
        }

        $request->session()->regenerate();
        $request->session()->put(self::PENDING, [
            'id' => $user->id,
            'admin' => $admin,
            'remember' => $remember,
            'stamp' => $this->stamp($user),
            'until' => now()->addMinutes(5)->timestamp,
        ]);

        return redirect($admin ? '/admin/login' : '/login');
    }

    public function verify(Request $request, TwoFactor $authentication): HttpResponse
    {
        $admin = $request->is('admin/*');
        $user = $this->pendingUser($request, $admin);
        if ($user === null) {
            return $this->cancel($request);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'recovery' => ['sometimes', 'boolean'],
        ]);
        $key = 'clubarr:login:two-factor:'.$user->id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429);
        RateLimiter::hit($key, 60);

        $verified = ($data['recovery'] ?? false)
            ? $authentication->consumeRecoveryCode($user, $data['code'])
            : $user->app_authentication_secret !== null && $authentication->verify($user->app_authentication_secret, $data['code']);

        if (! $verified) {
            throw ValidationException::withMessages(['code' => __('That code was not accepted.')]);
        }
        RateLimiter::clear($key);

        return $this->finish($request, $user, $admin, (bool) $request->session()->get(self::PENDING.'.remember'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING);

        return redirect($request->is('admin/*') ? '/admin/login' : '/login');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('filament.app.auth.login');
    }

    private function pendingUser(Request $request, bool $admin): ?User
    {
        $pending = $request->session()->get(self::PENDING);
        if ($pending === null || $pending['until'] <= now()->timestamp || $pending['admin'] !== $admin) {
            return null;
        }
        $user = User::find($pending['id']);
        if ($user === null || ! $this->allowed($user, $admin) || blank($user->app_authentication_secret)
            || ! hash_equals($pending['stamp'], $this->stamp($user))) {
            return null;
        }

        return $user;
    }

    private function stamp(User $user): string
    {
        return hash('sha256', $user->getAuthPassword().'|'.$user->app_authentication_secret);
    }

    private function allowed(User $user, bool $admin): bool
    {
        return $user->disabled_at === null && (! $admin || $user->is_admin);
    }

    private function finish(Request $request, User $user, bool $admin, bool $remember): HttpResponse
    {
        $request->session()->forget([self::PENDING, 'clubarr.sso']);
        Auth::login($user, $remember);
        $request->session()->regenerate();
        // A single sign-on that waited for this account's own sign-in is linked now.
        SingleSignOn::linkPending($user);
        LoginGuard::succeeded($user->email);

        return Inertia::location(redirect()->intended($admin ? '/admin' : '/'));
    }
}
