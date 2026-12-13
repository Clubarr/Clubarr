<?php

namespace App\Http\Controllers;

use App\MediaServers\Contracts\CreatesUsers;
use App\MediaServers\Contracts\SharesWithPlexAccounts;
use App\MediaServers\Contracts\UsesClaimLinks;
use App\MediaServers\Contracts\VerifiesLogins;
use App\MediaServers\Data\PlexIdentity;
use App\MediaServers\MediaServerException;
use App\MediaServers\PlexShareException;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Applications;
use App\Services\Audit;
use App\Services\ExistingUsers;
use App\Services\InvitationCelebration;
use App\Services\InvitationProblem;
use App\Services\InvitationProgress;
use App\Services\NewOnServers;
use App\Services\PlexLogin;
use App\Services\Redeemer;
use App\Services\SiteSettings;
use App\Services\Waitlist;
use App\Services\WizardSteps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

final class JoinController
{
    public function show(Request $request, ?string $code = null): Response
    {
        $invitation = $code === null ? null : Invitation::findByCode($code);
        $problem = $invitation?->problem() ?? ($code !== null && $invitation === null ? __('This invitation code is not valid.') : null);
        $member = $this->member($request);
        $details = null;
        $waitlist = false;
        if ($invitation !== null && $problem === null) {
            if (! ($member->is_admin ?? false)) {
                app(InvitationProgress::class)->opened($invitation);
            }
            try {
                Redeemer::checkSeats($invitation, $member);
                $details = $this->details($request, $invitation, $code, $member);
            } catch (InvitationProblem $error) {
                $problem = $error->getMessage();
                $waitlist = $error->full && Waitlist::enabled();
            }
        }

        return Inertia::render('Join', [
            'invitation' => $details,
            'celebration' => $details !== null && ! $details['confirmOwn']
                ? InvitationCelebration::for($invitation) : null,
            'posters' => $details !== null ? Inertia::defer(fn () => $this->posters($invitation)) : [],
            'problem' => $problem,
            'waitlistUrl' => $waitlist ? route('filament.app.waitlist') : null,
            'renewUrl' => $invitation !== null && $this->renewable($invitation) ? route('filament.app.join.renew', $code) : null,
            'codeUrl' => route('filament.app.join.find'),
            'loginUrl' => route('filament.app.auth.login'),
        ]);
    }

    public function find(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:80']]);
        $code = Invitation::normalize($data['code']);

        return to_route('filament.app.join', ['code' => $code === '' ? null : $code]);
    }

    private function details(Request $request, Invitation $invitation, string $code, ?User $member): array
    {
        $plex = $this->serversNeeding($invitation, $member, SharesWithPlexAccounts::class) !== [];
        $pin = $request->session()->get('join.plex.pin');
        $settings = app(SiteSettings::class);

        return [
            'servers' => $invitation->mediaServers->where('is_enabled', true)->map(fn (MediaServer $server) => [
                'name' => $server->name, 'type' => $server->type->label(),
            ])->values(),
            'days' => $invitation->access_days, 'expires' => $invitation->expires_at?->translatedFormat('j F Y'),
            'greeting' => $invitation->greeting, 'from' => $invitation->by_member ? $invitation->creator?->name : null,
            'welcome' => $settings->get('invite_welcome'),
            'guides' => app(WizardSteps::class)->forDisplayBeforeJoining($invitation),
            'member' => $member === null ? null : ['name' => $member->name, 'email' => $member->email],
            'confirmOwn' => ($member->is_admin ?? false) && ! $request->session()->get('join.own.'.$invitation->id),
            'needsUsername' => count($this->serversNeeding($invitation, $member, CreatesUsers::class)),
            'silo' => $this->serversNeeding($invitation, $member, UsesClaimLinks::class) !== [],
            'plex' => $plex ? [
                'name' => $this->plexIdentity($request, $invitation)?->username,
                'pending' => is_array($pin) && ($pin['invitation'] ?? null) === $invitation->id,
                'startUrl' => route('filament.app.join.plex.start', $code),
                'checkUrl' => route('filament.app.join.plex.check', $code),
            ] : null,
            'linkable' => $settings->get('link_existing') === '0' ? [] : array_map(
                fn (MediaServer $server) => $server->name, $this->serversNeeding($invitation, $member, VerifiesLogins::class)),
            'newsletter' => $settings->get('mail_enabled') === '1' && ! ($member->newsletter ?? false),
            'storeUrl' => route('filament.app.join.store', $code),
            'ownUrl' => route('filament.app.join.own', $code),
            'signOutUrl' => route('filament.app.join.sign-out', $code),
        ];
    }

    private function posters(Invitation $invitation): array
    {
        try {
            return app(NewOnServers::class)->forInvitation($invitation);
        } catch (Throwable) {
            return [];
        }
    }

    public function store(Request $request, string $code, Redeemer $redeemer): RedirectResponse
    {
        $invitation = $this->usable($code);
        $member = $this->member($request);
        abort_if(($member->is_admin ?? false) && ! $request->session()->get('join.own.'.$invitation->id), 403);
        $linkable = app(SiteSettings::class)->get('link_existing') === '0' ? [] : $this->serversNeeding($invitation, $member, VerifiesLogins::class);
        $link = $request->boolean('existing') && $linkable !== [];
        $creators = $this->serversNeeding($invitation, $member, CreatesUsers::class);
        $needsUsername = $link ? array_diff(array_column($creators, 'id'), array_column($linkable, 'id')) !== [] : $creators !== [];
        $identity = $this->plexIdentity($request, $invitation);
        $needsPlex = $this->serversNeeding($invitation, $member, SharesWithPlexAccounts::class) !== [];
        $data = $request->validate([
            'name' => [$member === null ? 'required' : 'nullable', 'string', 'max:100'],
            'email' => $member === null ? ['required', 'email', 'max:190', 'unique:users,email'] : ['exclude'],
            'username' => [$needsUsername ? 'required' : 'nullable', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/D'],
            'password' => [$member === null || $needsUsername ? 'required' : 'nullable', 'confirmed', Password::min(10)->letters()->numbers()],
            'existing' => ['sometimes', 'boolean'],
            'existing_username' => [$link ? 'required' : 'nullable', 'string', 'max:100'],
            'existing_password' => [$link ? 'required' : 'nullable', 'string', 'max:200'],
            'plex_account' => ['nullable', 'string', 'max:190', 'regex:~^[A-Za-z0-9._+@-]{2,190}$~D'],
            'newsletter' => ['sometimes', 'boolean'],
        ], ['email.unique' => __('An account with this email exists. Sign in first, then open the invitation link again.')]);
        $plex = null;
        if ($needsPlex) {
            if ($identity !== null) {
                $plex = ['identity' => $identity, 'token' => (string) $request->session()->get('join.plex.done.token')];
            } elseif (filled($data['plex_account'] ?? null)) {
                $account = $data['plex_account'];
                $plex = ['identity' => new PlexIdentity('', $account, str_contains($account, '@') ? $account : null), 'token' => ''];
            } else {
                throw ValidationException::withMessages(['plex_account' => __('Sign in with Plex, or type your Plex email or user name.')]);
            }
        }
        $linked = [];
        foreach ($link ? $linkable : [] as $server) {
            try {
                $linked[$server->id] = app(ExistingUsers::class)->verify($server, $data['existing_username'], $data['existing_password']);
            } catch (RuntimeException $error) {
                throw ValidationException::withMessages(['existing_password' => $error->getMessage()]);
            }
        }

        try {
            $user = $redeemer->redeem(
                $invitation, $member, $member === null ? ['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']] : null,
                $data['username'] ?? '', $data['password'] ?? null, $plex, $linked,
            );
        } catch (InvitationProblem $error) {
            throw ValidationException::withMessages(['invitation' => $error->getMessage()]);
        } catch (MediaServerException $error) {
            $this->failRedemption($invitation, $error);
        }

        Redeemer::followUp($invitation, $user, 'newsletter', function () use ($data, $user): void {
            if (($data['newsletter'] ?? false) && ! $user->newsletter && app(SiteSettings::class)->get('mail_enabled') === '1') {
                $user->forceFill(['newsletter' => true])->save();
                Audit::log('newsletter.subscribed', $user, [], $user->id);
            }
        });
        Redeemer::followUp($invitation, $user, 'progress', fn () => app(InvitationProgress::class)->joined($invitation, $user, $member !== null));
        $request->session()->forget(['join.plex.done', 'join.plex.pin', 'join.own.'.$invitation->id]);
        if ($member === null) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        return to_route('filament.app.studio.start', ['invitation' => $invitation->id]);
    }

    private function failRedemption(Invitation $invitation, MediaServerException $error): never
    {
        if ($error->userTaken) {
            throw ValidationException::withMessages(['username' => $error->getMessage()]);
        }
        $plex = $error instanceof PlexShareException;
        Log::warning('Clubarr: invitation could not be redeemed.', ['invitation' => $invitation->id, 'status' => $error->status]);
        Audit::log('invitation.redeem_failed', $invitation, array_filter([
            'invitation' => $invitation->id, 'reason' => $plex ? $error->reason : 'media_server_refused', 'status' => $error->status,
        ], fn ($value) => $value !== null));

        throw ValidationException::withMessages(['invitation' => $plex ? $error->getMessage() : __('Your user could not be made on the media server right now. Please try again later, or tell the person who invited you.')]);
    }

    public function signOut(Request $request, string $code): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('filament.app.join', $code);
    }

    public function useOwnAccount(Request $request, string $code): RedirectResponse
    {
        $invitation = $this->usable($code);
        abort_unless($this->member($request)?->is_admin, 403);
        $request->session()->put('join.own.'.$invitation->id, true);

        return to_route('filament.app.join', $code);
    }

    public function renew(Request $request, string $code, Applications $applications): RedirectResponse
    {
        $old = Invitation::findByCode($code);
        abort_unless($old !== null && $this->renewable($old), 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:190'], 'message' => ['nullable', 'string', 'max:1000']]);
        $applications->askRenewal($old, $data['name'], $data['email'], $data['message'] ?? null);
        Inertia::flash('renewed', true);

        return to_route('filament.app.join', $code);
    }

    public function startPlex(Request $request, string $code, PlexLogin $login): JsonResponse
    {
        $invitation = $this->usable($code);
        abort_if($this->serversNeeding($invitation, $this->member($request), SharesWithPlexAccounts::class) === [], 404);
        try {
            $pin = $login->start(route('filament.app.join', $code));
        } catch (Throwable) {
            return response()->json(['message' => __('plex.tv could not be reached. Please try again.')], 503);
        }
        $request->session()->forget('join.plex.done');
        $request->session()->put('join.plex.pin', ['id' => $pin['id'], 'code' => $pin['code'], 'invitation' => $invitation->id]);

        return response()->json(['url' => $pin['url']]);
    }

    public function checkPlex(Request $request, string $code, PlexLogin $login): JsonResponse
    {
        $invitation = $this->usable($code);
        $pin = $request->session()->get('join.plex.pin');
        if (! is_array($pin) || ($pin['invitation'] ?? null) !== $invitation->id) {
            return response()->json(['name' => $this->plexIdentity($request, $invitation)?->username]);
        }
        try {
            $token = $login->token((string) $pin['id'], (string) $pin['code']);
            $who = $token === null ? null : $login->identity($token);
        } catch (Throwable) {
            return response()->json(['name' => null], 503);
        }
        if ($who !== null) {
            $request->session()->forget('join.plex.pin');
            $request->session()->put('join.plex.done', ['invitation' => $invitation->id, 'id' => $who->id, 'username' => $who->username, 'email' => $who->email, 'token' => $token]);
        }

        return response()->json(['name' => $who?->username]);
    }

    private function usable(string $code): Invitation
    {
        $invitation = Invitation::findByCode($code);
        abort_unless($invitation?->isUsable(), 404);

        return $invitation;
    }

    private function member(Request $request): ?User
    {
        $user = $request->user();
        abort_if($user instanceof User && $user->disabled_at !== null, 403);

        return $user instanceof User ? $user : null;
    }

    private function renewable(Invitation $invitation): bool
    {
        return ! $invitation->is_template && $invitation->revoked_at === null && ! $invitation->awaiting_approval
            && (($invitation->expires_at?->isPast() ?? false) || ($invitation->max_uses !== null && $invitation->uses >= $invitation->max_uses));
    }

    /** @return list<MediaServer> */
    private function serversNeeding(Invitation $invitation, ?User $member, string $contract): array
    {
        $have = $member?->serverAccounts()->pluck('media_server_id')->all() ?? [];

        return $invitation->mediaServers->filter(fn (MediaServer $server) => $server->is_enabled && $server->type->can($contract) && ! in_array($server->id, $have, true))->values()->all();
    }

    private function plexIdentity(Request $request, Invitation $invitation): ?PlexIdentity
    {
        $done = $request->session()->get('join.plex.done');

        return is_array($done) && ($done['invitation'] ?? null) === $invitation->id
            ? new PlexIdentity((string) $done['id'], (string) $done['username'], $done['email'] ?? null) : null;
    }
}
