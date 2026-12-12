<?php

namespace App\Http\Controllers;

use App\Commerce\Invitations\GiftClaims;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\GiftEmailVerification;
use App\Services\Audit;
use App\Services\SiteMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * /claim/{token}: the gift recipient signs in or creates an account (even when public registration is
 * closed), verifies the exact recipient email, then continues to /join for provisioning. Registration never
 * grants media access; Redeemer re-checks the binding, single use and expiry atomically.
 */
final class GiftClaimController
{
    public function __construct(private readonly GiftClaims $claims) {}

    public function show(Request $request, string $token): Response
    {
        $invitation = $this->claims->find($token);
        $state = $this->claims->state($invitation, $request->user());
        if ($state === 'sign_in') {
            // Sign-in returns here, so the claim survives login.
            $request->session()->put('url.intended', route('filament.app.gift-claim', ['token' => $token]));
        }

        return Inertia::render('GiftClaim', [
            'state' => $state, 'token' => in_array($state, ['invalid', 'claimed', 'expired', 'unavailable'], true) ? null : $token,
            'recipient' => $invitation !== null && ! in_array($state, ['invalid', 'unavailable'], true) ? GiftClaims::mask($this->claims->recipientEmail($invitation)) : null,
            'signedInAs' => $request->user() ? GiftClaims::mask((string) $request->user()->email) : null,
            'expiresAt' => $invitation?->expires_at?->toIso8601String(),
        ]);
    }

    public function register(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->ready($token, null, 'sign_in');
        $email = $this->claims->recipientEmail($invitation);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        // The address is the recipient's, set by the server; an account with it must sign in instead.
        if (User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->exists()) {
            throw ValidationException::withMessages(['email' => __('An account with this email exists. Sign in first, then open the link again.')]);
        }
        $user = DB::transaction(fn () => User::query()->create(['name' => $data['name'], 'email' => $email, 'password' => $data['password']]));
        Audit::log('commerce.gift.account_created', $user, ['invitation' => $invitation->id], $user->id);
        Auth::login($user);
        $request->session()->regenerate();
        $this->sendVerification($user, $token);

        return to_route('filament.app.gift-claim', ['token' => $token]);
    }

    public function resend(Request $request, string $token): RedirectResponse
    {
        $this->ready($token, $request->user(), 'verify');
        $this->sendVerification($request->user(), $token);

        return back()->with('status', __('We sent a new confirmation link.'));
    }

    public function verify(Request $request, string $token, int $user, string $hash): RedirectResponse
    {
        $account = User::query()->findOrFail($user);
        $invitation = $this->claims->find($token);
        abort_if($invitation === null || ! hash_equals(sha1((string) $account->email), $hash)
            || $this->claims->state($invitation, $account) !== 'verify', 403);
        $account->forceFill(['email_verified_at' => now()])->save();
        Audit::log('commerce.gift.email_verified', $account, ['invitation' => $invitation->id], $account->id);
        if ($request->user()?->id !== $account->id) {
            $request->session()->put('url.intended', route('filament.app.gift-claim', ['token' => $token]));

            return to_route('filament.app.auth.login')->with('status', __('Email confirmed. Sign in to claim your gift.'));
        }

        return to_route('filament.app.gift-claim', ['token' => $token]);
    }

    public function claim(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->ready($token, $request->user(), 'ready');
        Audit::log('commerce.gift.claim_started', $invitation, [], $request->user()->id);

        // Provisioning (Plex, Jellyfin, Emby, Silo) is the regular join flow; Redeemer re-checks the binding.
        return redirect('/join/'.$invitation->code());
    }

    private function ready(string $token, ?User $user, string $expected): Invitation
    {
        $invitation = $this->claims->find($token);
        if ($this->claims->state($invitation, $user) !== $expected) {
            throw ValidationException::withMessages(['claim' => __('This gift cannot be claimed from here. Reload the page to see what to do next.')]);
        }

        return $invitation;
    }

    private function sendVerification(User $user, string $token): void
    {
        try {
            app(SiteMail::class)->apply();
            $url = URL::temporarySignedRoute('filament.app.gift-claim.verify', now()->addHour(), ['token' => $token, 'user' => $user->id, 'hash' => sha1((string) $user->email)]);
            $user->notify(new GiftEmailVerification($url));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
