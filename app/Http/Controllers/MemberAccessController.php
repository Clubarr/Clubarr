<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Contracts\CreatesUsers;
use App\MediaServers\Contracts\UsesClaimLinks;
use App\MediaServers\Contracts\VerifiesLogins;
use App\Models\Announcement;
use App\Models\ExtensionRequest;
use App\Models\MediaServer;
use App\Models\MovieNight;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\ExistingUsers;
use App\Services\MemberHighlights;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use App\Services\Waitlist;
use App\Support\AccountSummary;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

final class MemberAccessController
{
    public function show(Request $request, AccessManager $access, MemberHighlights $highlights): Response
    {
        /** @var User $member */
        $member = $request->user();
        $access->refreshMemberPending($member);
        $accounts = $member->serverAccounts()->with('mediaServer.libraries')->orderBy('id')->get();
        $canWatch = $member->hasActiveAccess();

        return Inertia::render('MemberAccess', StudioLayout::for($member, 'access') + [
            'summary' => AccountSummary::of($member),
            'expired' => $member->hasAccessExpired(),
            'hasActiveAccess' => $canWatch,
            'accounts' => $accounts->map(function (ServerAccount $account) use ($canWatch, $member) {
                $server = $account->mediaServer;
                $active = $account->status === AccountStatus::Active;
                $silo = $server->type->can(UsesClaimLinks::class);
                $pending = $account->status === AccountStatus::Pending;
                $canSetUp = $pending && $server->is_enabled && ! $member->hasAccessExpired();

                $checked = Cache::get('clubarr:access-check:'.$account->id);

                return [
                    'id' => $account->id, 'name' => $server->name, 'type' => $server->type->label(), 'username' => $account->remote_username,
                    'status' => $account->status->value, 'label' => $account->status->label(),
                    'returnUrl' => $account->status === AccountStatus::Disabled && $account->inactive_paused_at !== null && Waitlist::enabled()
                        ? route('filament.app.waitlist', ['return' => 1]) : null,
                    'libraries' => $account->library_ids === null ? null : $server->libraries->whereIn('external_id', $account->library_ids)->pluck('name')->values(),
                    'watch' => $active && $server->is_enabled && $canWatch ? $server->watchUrl() : null,
                    'claim' => $canSetUp && $silo && self::validLink($account->claim_url) ? $account->claim_url : null,
                    'renew' => $canSetUp && $silo ? route('filament.app.studio.access.claim', $account) : null,
                    'plex' => $canSetUp && $server->type === ServerType::Plex,
                    'lastCheck' => is_int($checked) ? Carbon::createFromTimestamp($checked)->diffForHumans() : null,
                    'checkUrl' => $canSetUp && (($silo && $account->claim_id !== null) || $server->type === ServerType::Plex)
                        ? route('filament.app.studio.access.check', $account) : null,
                    'helpUrl' => route('filament.app.studio.help', ['server' => $server->id]),
                    'password' => $active && $account->remote_id !== null && ($silo || $server->type->can(CreatesUsers::class))
                        ? ['url' => route('filament.app.studio.access.password', $account), 'external' => $silo] : null,
                ];
            }),
            'announcements' => Announcement::bannersFor($member)->map(fn (Announcement $entry) => $entry->bannerData()),
            'linkable' => $this->linkable($member)->map->only(['id', 'name']),
            'linkUrl' => route('filament.app.studio.access.link'),
            'extensionUrl' => MemberRequests::canAskForTime($member) ? route('filament.app.studio.access.extension') : null,
            'extensionPending' => ExtensionRequest::query()->where('user_id', $member->id)->where('status', 'pending')->exists(),
            'helpText' => app(SiteSettings::class)->get('help_text'),
            // Retain the old partial response for existing clients; the access page no longer loads it.
            'highlights' => Inertia::optional(fn () => $highlights->for($member, $accounts->isNotEmpty())),
        ]);
    }

    public function check(Request $request, int $account, AccessManager $access): RedirectResponse
    {
        $owned = $this->ownAccount($request, $account);
        abort_unless($owned->mediaServer->is_enabled && ! $owned->user->hasAccessExpired(), 403);
        if ($owned->status === AccountStatus::Pending) {
            $access->refreshPending($owned);
        }
        Inertia::flash('notice', $owned->status === AccountStatus::Active
            ? __('Server access is active.') : __('Clubarr could not confirm access yet. Complete the server setup or contact support.'));

        return redirect(route('filament.app.studio.access').'#server-'.$owned->id);
    }

    public function password(Request $request, int $account): HttpResponse
    {
        $owned = $this->ownAccount($request, $account);
        abort_unless($owned->status === AccountStatus::Active && $owned->remote_id !== null, 403);
        $driver = $owned->mediaServer->driver();
        abort_unless($driver instanceof CreatesUsers || $driver instanceof UsesClaimLinks, 403);

        $password = $driver instanceof CreatesUsers
            ? $request->validate(['password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]])['password']
            : '';
        try {
            if ($driver instanceof UsesClaimLinks) {
                $url = $driver->passwordResetLink($owned->remote_id);
                if (! self::validLink($url)) {
                    throw new RuntimeException('Invalid reset link.');
                }
                Audit::log('account.password_link', $owned, ['server' => $owned->mediaServer->name]);

                return Inertia::location($url);
            }

            $driver->setPassword($owned->remote_id, $password);
        } catch (Throwable $error) {
            report($error);
            throw ValidationException::withMessages(['access' => __('The password could not be changed right now. Please try again later.')]);
        }

        Audit::log('account.password_changed', $owned, ['server' => $owned->mediaServer->name]);

        return $this->done(__('Your password for :server is changed.', ['server' => $owned->mediaServer->name]));
    }

    public function claim(Request $request, int $account): RedirectResponse
    {
        $owned = $this->ownAccount($request, $account);
        $driver = $owned->mediaServer->driver();
        abort_unless($owned->status === AccountStatus::Pending && $driver instanceof UsesClaimLinks, 403);
        try {
            $claim = $driver->createClaim($owned->library_ids);
            $owned->update(['claim_url' => $claim->url, 'claim_id' => $claim->id]);
        } catch (Throwable $error) {
            report($error);
            throw ValidationException::withMessages(['access' => __('No new link right now. Please try again later, or ask us.')]);
        }

        Audit::log('account.new_claim', $owned, ['server' => $owned->mediaServer->name]);

        return $this->done(__('Here is a new link. Open it to choose your user name and password.'));
    }

    public function link(Request $request, ExistingUsers $existing): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate([
            'server' => ['required', 'integer'],
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $server = $this->linkable($member)->firstWhere('id', (int) $data['server']);
        abort_if($server === null, 404);
        try {
            $remote = $existing->verify($server, $data['username'], $data['password']);
            $existing->link($member, $server, $remote, 'member');
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['access' => $error->getMessage()]);
        }

        return $this->done(__('Linked. :server is on your page now.', ['server' => $server->name]));
    }

    public function extension(Request $request, MemberRequests $extensions): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        try {
            $extensions->askForTime($member, $data['note'] ?? null);
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['access' => $error->getMessage()]);
        }

        return $this->done(__('Asked. You get a mail when it is decided.'));
    }

    public function attendance(Request $request, int $night): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate(['coming' => ['required', 'boolean'], 'community' => ['sometimes', 'boolean']]);
        abort_unless(MovieNight::upcomingFor($member)->contains('id', $night), 404);
        if ($data['coming']) {
            $member->movieNights()->syncWithoutDetaching([$night]);
        } else {
            $member->movieNights()->detach($night);
        }

        return $request->boolean('community') ? to_route('filament.app.studio.club', ['tab' => 'events']) : to_route('filament.app.studio.access');
    }

    private function ownAccount(Request $request, int $id): ServerAccount
    {
        /** @var User $member */
        $member = $request->user();

        return $member->serverAccounts()->with('mediaServer')->findOrFail($id);
    }

    /** @return Collection<int, MediaServer> */
    private function linkable(User $member): Collection
    {
        if (app(SiteSettings::class)->get('link_existing') === '0') {
            return new Collection;
        }

        return MediaServer::query()->where('is_enabled', true)->whereNotIn('id', $member->serverAccounts()->pluck('media_server_id'))
            ->orderBy('name')->get()->filter(fn (MediaServer $server) => $server->type->can(VerifiesLogins::class))->values();
    }

    private static function validLink(?string $url): bool
    {
        return $url !== null && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('notice', $message);

        return to_route('filament.app.studio.access');
    }
}
