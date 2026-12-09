<?php

namespace App\Analytics;

use App\Enums\AccountStatus;
use App\Integrations\Tracearr;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/** Correlate history by documented provider IDs, never a display alias. */
final class TracearrHistoryIdentity
{
    /** @var array<string, array{identity: string, server: string, type: string, external: string}>|null */
    private ?array $correlations = null;

    /** @var array<int, Collection<int, ServerAccount>> */
    private array $local = [];

    public function __construct(private Tracearr $tracearr) {}

    /** @param  array<string, mixed>  $play */
    public function account(MediaServer $server, array $play, int $started): ?ServerAccount
    {
        $user = $play['user'] ?? null;
        if (! is_array($user) || ! is_string($user['id'] ?? null) || ! is_string($user['server_user_id'] ?? null)) {
            return null;
        }
        if ($this->correlations === null) {
            try {
                $this->correlations = $this->tracearr->accountCorrelations();
            } catch (Throwable) {
                $this->correlations = [];
            }
        }
        $correlation = $this->correlations[$user['server_user_id']] ?? null;
        if ($correlation === null || $correlation['identity'] !== $user['id'] || $correlation['server'] !== $server->tracearr_server_id
            || $correlation['type'] !== $server->type->value) {
            return null;
        }
        $accounts = $this->local[$server->id] ??= ServerAccount::query()->where('media_server_id', $server->id)
            ->whereNotNull('remote_id')->get(['user_id', 'remote_id', 'remote_username', 'status', 'created_at']);
        $matches = $accounts->filter(fn (ServerAccount $account) => $account->remote_id === $correlation['external']);
        if ($matches->count() !== 1) {
            return null;
        }
        $account = $matches->first();

        return $account !== null && $account->status === AccountStatus::Active && $account->created_at !== null && $account->created_at->getTimestamp() <= $started ? $account : null;
    }
}
