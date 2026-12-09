<?php

namespace App\Analytics;

use App\Enums\AccountStatus;
use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Contracts\ReadsSessions;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Database\Eloquent\Collection;

/** Member-safe view of the same native snapshot used by admin analytics. */
final class MemberLiveSessions
{
    /** @return Collection<int, ServerAccount> */
    private function accounts(User $member): Collection
    {
        return $member->serverAccounts()->with('mediaServer')->where('status', AccountStatus::Active)->whereNotNull('remote_id')
            ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->get();
    }

    public function available(User $member): bool
    {
        return $this->accounts($member)->contains(fn (ServerAccount $account) => $account->mediaServer->type->can(ReadsSessions::class));
    }

    /** @return array{at: string|null, streams: list<array<string, mixed>>|null, partial: bool} */
    public function snapshot(User $member): array
    {
        $accounts = $this->accounts($member);
        $live = ActivityCollector::live();
        $fresh = ActivityCollector::fresh($live);
        $servers = [];
        $partial = false;
        foreach ($accounts->groupBy('media_server_id') as $id => $group) {
            $server = $group->first()->mediaServer;
            $observation = ActivityCollector::observation($server, $live, $fresh);
            if ($server->monitoring_source === 'tracearr' || $observation['state'] !== 'ok' || $observation['source'] !== 'native') {
                $partial = true;

                continue;
            }
            $servers[$id] = $server;
        }
        if ($servers === []) {
            return ['at' => null, 'streams' => null, 'partial' => $partial];
        }
        $ids = ServerAccount::query()->whereIn('media_server_id', array_keys($servers))->whereNotNull('remote_id')->get(['media_server_id', 'remote_id', 'user_id', 'status'])
            ->groupBy(fn (ServerAccount $account) => $account->media_server_id.'|'.$account->remote_id);
        $streams = [];
        foreach ($live['sessions'] as $row) {
            $server = $servers[$row['serverId']] ?? null;
            if ($server === null || ! empty($row['stale']) || ! is_string($row['userId'] ?? null) || ! is_string($row['key'] ?? null)) {
                continue;
            }
            $matches = $ids->get($server->id.'|'.$row['userId']);
            $account = $matches?->count() === 1 ? $matches->first() : null;
            if ($account === null || $account->user_id !== $member->id || $account->status !== AccountStatus::Active) {
                continue;
            }
            $streams[] = [
                'id' => $this->id($server, $row['key']),
                'title' => implode(' · ', array_filter([$row['title'] ?? null, $row['episode'] ?? null])),
                'details' => implode(' · ', array_filter([$row['device'] ?? null, $row['client'] ?? null, $server->name])),
                'canStop' => $server->type->can(ControlsSessions::class) && is_string($row['controlId'] ?? null) && $row['controlId'] !== '',
            ];
        }

        return ['at' => $live['at'], 'streams' => $streams, 'partial' => $partial];
    }

    private function id(MediaServer $server, string $key): string
    {
        return 'native:'.$server->id.':'.hash('sha256', $key);
    }

    /** Re-read native sessions and current ownership before a remote mutation. */
    public function stop(User $member, string $id): bool
    {
        if (! preg_match('/^native:(\d+):[a-f0-9]{64}$/D', $id, $match)) {
            return false;
        }
        $visible = collect($this->snapshot($member)['streams'] ?? [])->firstWhere('id', $id);
        if ($visible === null || ! $visible['canStop']) {
            return false;
        }
        $server = MediaServer::query()->find((int) $match[1]);
        if ($server === null || ! $server->is_enabled || $server->monitoring_source === 'tracearr') {
            return false;
        }
        $driver = $server->driver();
        if (! $driver instanceof ReadsSessions || ! $driver instanceof ControlsSessions) {
            return false;
        }
        foreach ($driver->sessions() as $session) {
            if ($this->id($server, $session->key) !== $id || $session->userId === null || $session->controlId === null || $session->controlId === '') {
                continue;
            }
            $matches = ServerAccount::query()->where('media_server_id', $server->id)->where('remote_id', $session->userId)->get();
            $account = $matches->count() === 1 ? $matches->first() : null;
            if ($account === null || $account->user_id !== $member->id || $account->status !== AccountStatus::Active || $account->remote_id !== $session->userId) {
                return false;
            }
            $driver->stopSession($session->controlId, __('Stopped from your account.'));
            Audit::log('stream.stopped', $member, ['by' => 'member', 'source' => 'native', 'server' => $server->id]);

            return true;
        }

        return false;
    }
}
