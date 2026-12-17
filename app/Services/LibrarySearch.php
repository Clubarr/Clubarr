<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\MediaServers\Contracts\SearchesLibrary;
use App\MediaServers\MediaServerException;
use App\Models\User;

final class LibrarySearch
{
    /** @return list<array{id: int, name: string, watch: string}> */
    public function directServers(User $member): array
    {
        if (! $member->hasActiveAccess()) {
            return [];
        }

        return $member->serverAccounts()->where('status', AccountStatus::Active)
            ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))
            ->with('mediaServer')->orderBy('id')->get()
            ->filter(fn ($account) => ! $account->mediaServer->type->can(SearchesLibrary::class) || $account->remote_id === null)
            ->map(fn ($account) => ['id' => $account->mediaServer->id, 'name' => $account->mediaServer->name, 'watch' => $account->mediaServer->watchUrl()])
            ->unique('id')->values()->all();
    }

    /** @return array{groups: list<array{id: int, name: string, items: list<array{id: string, title: string, type: string, year: int|null, watch: string}>}>, unchecked: list<array{id: int, name: string, watch: string}>, checked: int} */
    public function for(User $member, string $query): array
    {
        $result = ['groups' => [], 'unchecked' => [], 'checked' => 0];
        if (! $member->hasActiveAccess() || mb_strlen($query) < 2) {
            return $result;
        }

        $accounts = $member->serverAccounts()->where('status', AccountStatus::Active)
            ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))
            ->with('mediaServer')->orderBy('id')->get();

        foreach ($accounts as $account) {
            $server = $account->mediaServer;
            try {
                $driver = $server->driver();
                $items = $driver instanceof SearchesLibrary && $account->remote_id !== null
                    ? $driver->searchLibrary($account, $query) : null;
            } catch (MediaServerException) {
                $items = null;
            }
            if ($items === null) {
                $result['unchecked'][] = ['id' => $server->id, 'name' => $server->name, 'watch' => $server->watchUrl()];

                continue;
            }
            $result['checked']++;
            if ($items !== []) {
                $result['groups'][] = ['id' => $server->id, 'name' => $server->name, 'items' => $items];
            }
        }

        return $result;
    }
}
