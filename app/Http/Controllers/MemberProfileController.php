<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\MediaServers\Contracts\CreatesUsers;
use App\Models\ExtraUser;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\EmailChangeLink;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\DiscordSync;
use App\Services\FamilyUsers;
use App\Services\MemberAccountProtection;
use App\Services\MemberHistory;
use App\Services\MemberInbox;
use App\Services\Requests as MediaRequests;
use App\Services\SelfService;
use App\Services\SingleSignOn;
use App\Services\SiteSettings;
use App\Services\WebPush;
use App\Support\AccountSummary;
use App\Support\DeviceName;
use App\Support\Languages;
use App\Support\MemberNotifications;
use App\Support\StudioLayout;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class MemberProfileController
{
    /** @return array<string, string> */
    private function actions(): array
    {
        return collect(['update', 'sessions', 'preferences', 'delete', 'family', 'remove-family', 'pause', 'resume', 'move'])
            ->mapWithKeys(fn (string $action) => [$action => route('filament.app.profile.action', $action)])->all();
    }

    public function show(Request $request, SiteSettings $settings, FamilyUsers $family, SelfService $service): Response
    {
        /** @var User $member */
        $member = $request->user();
        $sessions = config('session.driver') === 'database'
            ? DB::table((string) config('session.table', 'sessions'))->where('user_id', $member->id)->latest('last_activity')->limit(20)->get()
                ->map(fn (object $row) => [
                    'name' => DeviceName::from($row->user_agent),
                    'active' => Carbon::createFromTimestamp((int) $row->last_activity)->diffForHumans(),
                    'ip' => $row->ip_address,
                    'current' => hash_equals($request->session()->getId(), (string) $row->id),
                ])
            : [];
        $activeAccounts = $member->loadMissing('serverAccounts.mediaServer')->serverAccounts->where('status', AccountStatus::Active);
        $remaining = $family->remaining($member);

        return Inertia::render('MemberProfile', StudioLayout::for($member, 'account') + [
            'account' => ['name' => $member->name, 'email' => $member->email, 'admin' => $member->is_admin, 'twoFactor' => filled($member->app_authentication_secret)],
            'devices' => $sessions,
            'actions' => $this->actions(),
            'preferences' => [
                'mail' => $settings->get('mail_enabled') === '1', 'digest' => (bool) $member->digest,
                'newsletter' => $member->newsletter, 'episodes' => $member->episode_alerts,
                'episodeAlerts' => $settings->get('episode_alerts') !== '0',
            ],
            // Only the button's name and whether this account is linked: never the provider's settings or the subject.
            'sso' => SingleSignOn::enabled() && (SingleSignOn::forMembers() || $member->is_admin)
                ? ['label' => SingleSignOn::label(), 'linked' => $member->oidc_sub !== null] : null,
            'notifications' => [
                'channels' => MemberNotifications::availableChannels($member),
                'matrix' => (object) MemberNotifications::matrix($member),
                'discordLinkable' => MemberNotifications::discordLinkable($member),
                'save' => route('filament.app.profile.notifications'),
                'read' => route('filament.app.profile.notifications.read'),
            ] + MemberInbox::forMember($member),
            'discord' => app(DiscordSync::class)->enabled() ? [
                'linked' => $member->discord_id !== null, 'username' => $member->discord_username,
                'connect' => route('filament.app.discord.connect'), 'disconnect' => route('filament.app.discord.disconnect'),
            ] : null,
            'push' => WebPush::enabled() ? [
                'publicKey' => app(WebPush::class)->publicKey(),
                'subscribe' => route('filament.app.push.subscribe'), 'unsubscribe' => route('filament.app.push.unsubscribe'),
            ] : null,
            'access' => [
                'canPause' => $service->canPause($member), 'pauseDays' => SelfService::maxPauseDays(), 'pausedUntil' => $member->self_pause_until?->translatedFormat('j M Y'),
                'paused' => $member->self_paused_at !== null,
                'extraUsers' => $member->extraUsers()->with('mediaServer')->get()->map(static fn (ExtraUser $extra) => [
                    'id' => $extra->id, 'label' => $extra->label, 'username' => $extra->remote_username,
                    'server' => $extra->mediaServer->name, 'status' => $extra->status->label(),
                ]),
                'familyServers' => $remaining > 0 ? $family->servers($member, $activeAccounts)->map(static fn (ServerAccount $account) => [
                    'id' => $account->media_server_id, 'name' => $account->mediaServer->name,
                ]) : [],
                'remaining' => $remaining,
                'moveFrom' => $activeAccounts->values()->map(static fn (ServerAccount $account) => [
                    'id' => $account->id, 'name' => $account->mediaServer->name,
                ]),
                'moveTo' => $member->hasActiveAccess() ? $service->targetsFor($member)->map(static fn (MediaServer $server) => [
                    'id' => $server->id, 'name' => $server->name, 'needsPassword' => $server->type->can(CreatesUsers::class),
                ]) : [],
            ],
            'security' => [
                'start' => route('filament.app.profile.two-factor.start'),
                'enable' => route('filament.app.profile.two-factor.enable'),
                'disable' => route('filament.app.profile.two-factor.disable'),
                'recover' => route('filament.app.profile.two-factor.recover'),
                'adminSetup' => $request->query('security') === 'required',
                'required' => $member->is_admin && $settings->get('admin_2fa_required') !== '0',
            ],
            'summary' => AccountSummary::of($member, activeServers: $activeAccounts->count()),
            'requestAccess' => app(MediaRequests::class)->accessSummary($member),
            'watchStats' => Inertia::defer(fn () => $this->watchStats($member)),
            'notice' => $request->session()->get('profileNotice'),
        ]);
    }

    /** Which kinds of message come by mail, Discord and push, for the signed-in member only. */
    public function notifications(Request $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $request->validate([
            'preferences' => ['required', 'array:'.implode(',', MemberNotifications::EVENTS)],
            'preferences.*' => ['array:'.implode(',', MemberNotifications::CHANNELS)],
            'preferences.*.*' => ['boolean'],
        ]);
        $input = [];
        foreach ((array) $request->input('preferences') as $event => $channels) {
            foreach ((array) $channels as $channel => $on) {
                $input[$event][$channel] = filter_var($on, FILTER_VALIDATE_BOOLEAN);
            }
        }
        MemberNotifications::save($member, $input);

        return back()->with('profileNotice', __('Notification settings saved.'));
    }

    public function readNotification(Request $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['id' => ['nullable', 'integer', 'min:1'], 'all' => ['nullable', 'boolean']]);
        abort_unless(isset($data['id']) || $request->boolean('all'), 422);
        MemberInbox::markRead($member, isset($data['id']) ? (int) $data['id'] : null);

        return back();
    }

    /** Save only the authenticated account's selected display mode. */
    public function theme(Request $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        if ($request->has('visual_effects')) {
            $data = $request->validate(['visual_effects' => ['required', 'boolean'], 'scope' => ['prohibited'], 'mode' => ['prohibited']]);
            $member->forceFill(['visual_effects' => (bool) $data['visual_effects']])->save();

            return back();
        }
        $data = $request->validate([
            'scope' => ['required', 'string', Rule::in(['member', 'admin'])],
            'mode' => ['required', 'string', Rule::in(['light', 'dark'])],
        ]);
        abort_if($data['scope'] === 'admin' && ! $member->is_admin, 403);
        $field = $data['scope'] === 'admin' ? 'admin_theme' : 'member_theme';
        $member->forceFill([$field => $data['mode']])->save();

        return back();
    }

    /** The member's own language, or back to the site's (empty). */
    public function locale(Request $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['locale' => ['nullable', 'string', Rule::in(array_keys(Languages::options()))]]);
        $locale = filled($data['locale'] ?? null) ? (string) $data['locale'] : null;
        if ($member->locale !== $locale) {
            $member->forceFill(['locale' => $locale])->save();
            Audit::log('member.locale_changed', $member, ['locale' => $locale ?? 'site'], $member->id);
        }

        return back();
    }

    public function action(Request $request, string $action): HttpResponse
    {
        /** @var User $member */
        $member = $request->user();
        if ($action === 'delete') {
            return $this->delete($request, $member);
        }
        try {
            $result = match ($action) {
                'update' => $this->update($request, $member),
                'sessions' => $this->signOutOthers($request, $member),
                'preferences' => $this->preferences($request, $member),
                'family' => $this->addFamily($request, $member),
                'remove-family' => $this->removeFamily($request, $member),
                'pause' => $this->pause($request, $member),
                'resume' => $this->resume($member),
                'move' => $this->move($request, $member),
                default => abort(404),
            };
        } catch (RuntimeException $error) {
            if ($error instanceof HttpExceptionInterface) {
                throw $error;
            }
            throw ValidationException::withMessages(['action' => $error->getMessage()]);
        }

        return $result instanceof HttpResponse ? $result : $this->done($result);
    }

    private function update(Request $request, User $member): string
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($member)],
            'password' => ['nullable', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $changed = $member->email !== $data['email'];
        if ($changed || filled($data['password'] ?? null)) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }
        $mail = $changed && app(SiteSettings::class)->get('mail_enabled') === '1';
        if ($changed) {
            Audit::log('member.email_change', $member, [], $member->id);
        }
        $member->name = $data['name'];
        if ($changed && ! $mail) {
            $member->email = $data['email'];
        }
        if (filled($data['password'] ?? null)) {
            $member->password = $data['password'];
        }
        $member->save();
        if ($mail) {
            $this->emailVerification($member, $data['email']);
        }

        return $mail ? __('Confirm the new address using the link we emailed you.') : __('Account saved.');
    }

    private function emailVerification(User $member, string $email): void
    {
        $expiry = now()->addMinutes(config('auth.verification.expire', 60));
        $parameters = ['id' => $member->id, 'email' => encrypt($email)];
        $verify = URL::temporarySignedRoute('filament.app.auth.email-change-verification.verify', $expiry, $parameters);
        parse_str((string) parse_url($verify, PHP_URL_QUERY), $query);
        $signature = (string) $query['signature'];
        Cache::put('filament:auth:email_change:verification:'.$signature, true, $expiry);
        $block = URL::temporarySignedRoute('filament.app.auth.email-change-verification.block-verification', $expiry, $parameters + ['verificationSignature' => $signature]);
        Notification::route('mail', $member->email)->notify(new EmailChangeLink($email, $block, false));
        Notification::route('mail', $email)->notify(new EmailChangeLink($email, $verify, true));
    }

    private function signOutOthers(Request $request, User $member): string
    {
        $data = $request->validate(['password' => ['required', 'current_password']]);
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $guard->logoutOtherDevices($data['password']);
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $member->id)
                ->where('id', '!=', $request->session()->getId())->delete();
        }
        Audit::log('member.signed_out_others', $member);

        return __('Signed out everywhere else.');
    }

    private function preferences(Request $request, User $member): string
    {
        $data = $request->validate(['digest' => ['sometimes', 'boolean'], 'newsletter' => ['sometimes', 'boolean'], 'episodes' => ['sometimes', 'boolean']]);
        $settings = app(SiteSettings::class);
        $actions = [];
        if ($settings->get('mail_enabled') === '1') {
            if (isset($data['digest']) && $data['digest'] !== (bool) $member->digest) {
                $member->forceFill(['digest' => $data['digest'], 'digest_sent_at' => $data['digest'] ? now() : $member->digest_sent_at]);
                $actions[] = $data['digest'] ? 'member.digest_on' : 'member.digest_off';
            }
            if (isset($data['newsletter']) && $data['newsletter'] !== $member->newsletter) {
                $member->forceFill(['newsletter' => $data['newsletter']]);
                $actions[] = $data['newsletter'] ? 'newsletter.subscribed' : 'newsletter.unsubscribed';
            }
        }
        if (isset($data['episodes']) && $settings->get('episode_alerts') !== '0') {
            $member->forceFill(['episode_alerts' => $data['episodes']]);
        }
        $member->save();
        foreach ($actions as $action) {
            Audit::log($action, $member, [], $member->id);
        }

        return __('Preferences saved.');
    }

    private function delete(Request $request, User $member): HttpResponse
    {
        abort_if($member->is_admin, 403);
        $request->validate(['password' => ['required', 'current_password']]);
        if (($reason = app(MemberAccountProtection::class)->reason($member)) !== null) {
            throw ValidationException::withMessages(['action' => $reason]);
        }
        if (app(AccessManager::class)->removeAll($member) !== []) {
            throw ValidationException::withMessages(['action' => __('Some media accounts could not be removed yet. Please try again or contact support.')]);
        }
        Audit::log('member.deleted_self', null, ['email' => $member->email]);
        app(DiscordSync::class)->sync($member->forceFill(['disabled_at' => now()]));
        Auth::logout();
        $member->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Inertia::location(route('filament.app.auth.login'));
    }

    private function addFamily(Request $request, User $member): string
    {
        $data = $request->validate([
            'server' => ['required', 'integer'], 'label' => ['required', 'string', 'max:60'],
            'username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/D'],
            'password' => ['required', Password::min(10)->letters()->numbers()],
        ]);
        app(FamilyUsers::class)->add($member, (int) $data['server'], $data['label'], $data['username'], $data['password']);

        return __('Family account created.');
    }

    private function removeFamily(Request $request, User $member): string
    {
        $data = $request->validate(['id' => ['required', 'integer']]);
        $extra = $member->extraUsers()->with('mediaServer')->findOrFail($data['id']);
        app(FamilyUsers::class)->remove($extra);

        return __('Family account removed.');
    }

    private function pause(Request $request, User $member): string
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:'.SelfService::maxPauseDays()]]);
        app(SelfService::class)->pause($member, (int) $data['days']);

        return __('Access paused.');
    }

    private function resume(User $member): string
    {
        app(SelfService::class)->resume($member);

        return __('Welcome back!');
    }

    private function move(Request $request, User $member): HttpResponse|string
    {
        $data = $request->validate(['from' => ['required', 'integer'], 'to' => ['required', 'integer'], 'password' => ['nullable', Password::min(10)->letters()->numbers()]]);
        $service = app(SelfService::class);
        $from = $member->serverAccounts()->with('mediaServer')->find($data['from']);
        $to = $service->targetsFor($member)->firstWhere('id', (int) $data['to']);
        if ($from === null || $to === null) {
            throw ValidationException::withMessages(['to' => __('You cannot move there right now.')]);
        }
        $new = $service->move($member, $from, $to, $data['password'] ?? null);
        if ($new->claim_url !== null && in_array(parse_url($new->claim_url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return Inertia::location($new->claim_url);
        }

        return __('Done. You are on :server now.', ['server' => $to->name]);
    }

    private function watchStats(User $member): ?array
    {
        try {
            return app(MemberHistory::class)->stats($member);
        } catch (Throwable) {
            return null;
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('notice', $message);

        return to_route('filament.app.auth.profile');
    }

    /** The member removes the plays Clubarr stored about them (their own only). */
    public function forgetHistory(Request $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $removed = PlaySession::forget($member);
        Audit::log('member.history_forgotten', $member, ['plays' => $removed, 'by' => 'member']);

        return back()->with('success', __('Your stored viewing history was removed.'));
    }
}
