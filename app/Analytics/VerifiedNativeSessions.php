<?php

namespace App\Analytics;

use App\Enums\AccountStatus;
use App\Models\PlaySession;
use App\Models\ServerAccount;
use Illuminate\Database\Eloquent\Collection;

/** Current native observations only; cached member labels are not authority. */
final class VerifiedNativeSessions
{
    /**
     * @param  Collection<int, PlaySession>  $plays
     * @param  array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>}  $snapshot
     * @return Collection<int, PlaySession>
     */
    public function filter(Collection $plays, array $snapshot): Collection
    {
        if (! ActivityCollector::fresh($snapshot)) {
            return new Collection;
        }
        $accounts = ServerAccount::query()->whereIn('media_server_id', $plays->pluck('media_server_id')->unique())
            ->whereNotNull('remote_id')->get(['media_server_id', 'remote_id', 'user_id', 'status'])
            ->groupBy(fn (ServerAccount $account) => $account->media_server_id.'|'.$account->remote_id);
        $verified = [];
        foreach ($snapshot['sessions'] as $row) {
            $server = $row['serverId'] ?? null;
            if (! is_int($server) || ! is_string($row['key'] ?? null) || ! is_string($row['userId'] ?? null) || ! empty($row['stale'])) {
                continue;
            }
            $sample = $snapshot['servers'][$server] ?? [];
            if (($sample['state'] ?? null) !== 'ok' || ($sample['source'] ?? 'native') !== 'native') {
                continue;
            }
            $matches = $accounts->get($server.'|'.$row['userId']);
            $account = $matches?->count() === 1 ? $matches->first() : null;
            if ($account !== null && $account->status === AccountStatus::Active) {
                $verified[$server][$row['key']] = $account->user_id;
            }
        }

        return $plays->filter(fn (PlaySession $play) => isset($verified[$play->media_server_id][$play->session_key])
            && $verified[$play->media_server_id][$play->session_key] === $play->user_id);
    }
}
