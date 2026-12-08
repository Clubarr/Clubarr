<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\ServerAccount;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Getting started (Phase 4): from a used invitation to watching. The steps
 * follow the real state of the member's server accounts; the only things
 * kept are the device they chose and the steps they ticked off
 * (users.onboarding), so they can come back to it from any browser.
 *
 * Members from before Phase 4 (onboarding is null) are never asked, unless
 * an account still waits for them; a used invitation starts it again.
 */
class MemberOnboarding
{
    public const DEVICES = ['phone_ios', 'phone_android', 'tablet', 'tv', 'computer', 'console', 'browser'];

    /** Steps the member ticks off themselves; the account step follows the servers. */
    public const TICKED = ['app', 'signin', 'watch'];

    /** The makers' own pages with every app (TVs, consoles, computers). */
    private const DOWNLOADS = [
        'jellyfin' => 'https://jellyfin.org/downloads/clients',
        'emby' => 'https://emby.media/download.html',
        'plex' => 'https://www.plex.tv/apps-devices/',
    ];

    /** A used invitation starts (or starts again) the steps; the device chosen before is kept. */
    public function start(User $member): void
    {
        $member->forceFill(['onboarding' => ['device' => $member->onboarding['device'] ?? null, 'done' => [], 'completed_at' => null]])->save();
    }

    public function pending(User $member): bool
    {
        if ($member->disabled_at !== null || $member->hasAccessExpired()) {
            return false;
        }
        $state = $member->onboarding;
        if ($state === null) {
            return $member->serverAccounts()->where('status', AccountStatus::Pending)->exists();
        }
        // No server accounts (access ended, paused or removed): nothing to set up; the home page says why.
        if ($this->accounts($member, null)->isEmpty()) {
            return false;
        }

        // Done by the real state too: a Plex invitation accepted after the steps were ticked.
        return ! $this->finished($member, $state);
    }

    /**
     * @param  array{device?: string|null, done?: list<string>}  $input  already validated
     */
    public function record(User $member, array $input): void
    {
        // Two quick clicks (a "Watch" link and a button) must not overwrite each other's tick.
        DB::transaction(function () use ($member, $input) {
            $fresh = User::query()->lockForUpdate()->findOrFail($member->id, ['id', 'onboarding']);
            $member->onboarding = $fresh->onboarding;
            $this->apply($member, $input);
        });
    }

    /** @param array{device?: string|null, done?: list<string>} $input */
    private function apply(User $member, array $input): void
    {
        $state = $member->onboarding ?? ['device' => null, 'done' => [], 'completed_at' => null];
        if (array_key_exists('device', $input)) {
            $state['device'] = $input['device'];
        }
        $state['done'] = array_values(array_unique([...($state['done'] ?? []), ...array_intersect($input['done'] ?? [], self::TICKED)]));
        if (($state['completed_at'] ?? null) === null && $this->finished($member, $state)) {
            $state['completed_at'] = now()->toIso8601String();
            Audit::log('member.onboarding_completed', $member, [], $member->id);
        }
        $member->forceFill(['onboarding' => $state])->save();
    }

    /**
     * @param  list<int>|null  $serverIds  only these servers (one invitation), or all of the member's
     * @return array{device: ?string, devices: list<string>, steps: list<array{key: string, state: string}>, accounts: list<array<string, mixed>>, complete: bool, percent: int}
     */
    public function state(User $member, ?array $serverIds = null): array
    {
        $accounts = $this->accounts($member, $serverIds);
        $state = $member->onboarding ?? ['device' => null, 'done' => []];
        $device = $state['device'] ?? null;
        $done = $this->done($state);
        $eligible = $member->disabled_at === null && ! $member->hasAccessExpired();
        $ready = $eligible && $accounts->isNotEmpty() && $accounts->every(fn (ServerAccount $a) => $a->mediaServer->is_enabled && $a->status === AccountStatus::Active);

        $flags = ['account' => $ready, 'device' => $device !== null, 'app' => in_array('app', $done, true),
            'signin' => in_array('signin', $done, true), 'watch' => in_array('watch', $done, true)];
        $steps = [];
        $current = false;
        foreach ($flags as $key => $isDone) {
            $steps[] = ['key' => $key, 'state' => $isDone ? 'done' : ($current ? 'todo' : 'current')];
            $current = $current || ! $isDone;
        }
        $complete = ! in_array(false, $flags, true);

        return [
            'device' => $device,
            'devices' => self::DEVICES,
            'steps' => $steps,
            'accounts' => $accounts->map(fn (ServerAccount $account) => $this->account($account, $device, $eligible))->values()->all(),
            'complete' => $complete,
            'percent' => (int) round(100 * count(array_filter($flags)) / count($flags)),
        ];
    }

    /** @return array<string, mixed> */
    private function account(ServerAccount $account, ?string $device, bool $eligible): array
    {
        $server = $account->mediaServer;
        $available = $eligible && $server->is_enabled;
        $ready = $available && $account->status === AccountStatus::Active;
        $pending = $available && $account->status === AccountStatus::Pending;

        return [
            'id' => $account->id,
            'name' => $server->name,
            'type' => $server->type->label(),
            'kind' => $server->type->value,
            'ready' => $ready,
            'setup' => $ready ? 'ready' : ($pending ? 'pending' : 'unavailable'),
            // The claim link comes from the server's answer (Silo): only an http(s) address is ever a link.
            'claimUrl' => $pending && preg_match('#^https?://#i', (string) $account->claim_url) === 1 ? $account->claim_url : null,
            'username' => $account->remote_username,
            'address' => ! $available || $server->type === ServerType::Plex ? null : $server->openUrl(),
            'watchUrl' => $ready ? $server->watchUrl() : null,
            'guide' => $device === null || ! $available ? null : ['device' => $device, 'links' => $this->links($server->type, $device, $server->watchUrl())],
        ];
    }

    /** @return list<array{kind: string, url: string}> where to get the app on this device (real, official addresses only) */
    private function links(ServerType $type, string $device, string $watch): array
    {
        $stores = collect($type->apps())->mapWithKeys(fn (array $app) => [str_starts_with($app[1], 'https://apps.apple.com/') ? 'app_store' : 'play_store' => $app[1]]);
        $downloads = self::DOWNLOADS[$type->value] ?? null;
        $links = match ($device) {
            'phone_ios' => [['app_store', $stores['app_store'] ?? null]],
            'phone_android' => [['play_store', $stores['play_store'] ?? null]],
            'tablet' => [['app_store', $stores['app_store'] ?? null], ['play_store', $stores['play_store'] ?? null]],
            'tv', 'console', 'computer' => [['downloads', $downloads]],
            default => [],
        };
        $links[] = ['browser', $watch];

        return array_values(array_map(fn (array $link) => ['kind' => $link[0], 'url' => $link[1]], array_filter($links, fn (array $link) => is_string($link[1]) && $link[1] !== '')));
    }

    /** @return Collection<int, ServerAccount> */
    private function accounts(User $member, ?array $serverIds): Collection
    {
        return $member->serverAccounts()->with('mediaServer')->whereIn('status', [AccountStatus::Active, AccountStatus::Pending])
            ->when($serverIds !== null && $serverIds !== [], fn ($query) => $query->whereIn('media_server_id', $serverIds))
            ->orderBy('id')->get();
    }

    /** @param array{device?: string|null, done?: list<string>} $state */
    private function done(array $state): array
    {
        $done = $state['done'] ?? [];
        // In a browser there is nothing to install.
        if (($state['device'] ?? null) === 'browser') {
            $done[] = 'app';
        }

        return $done;
    }

    /** @param array{device?: string|null, done?: list<string>} $state */
    private function finished(User $member, array $state): bool
    {
        $accounts = $this->accounts($member, null);
        $done = $this->done($state);

        return $member->disabled_at === null && ! $member->hasAccessExpired()
            && $accounts->isNotEmpty() && $accounts->every(fn (ServerAccount $a) => $a->mediaServer->is_enabled && $a->status === AccountStatus::Active)
            && ($state['device'] ?? null) !== null && array_diff(self::TICKED, $done) === [];
    }
}
