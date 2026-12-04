<?php

namespace App\MediaServers\Contracts;

use App\Models\ServerAccount;

interface SearchesLibrary
{
    /** @return list<array{id: string, title: string, type: string, year: int|null, watch: string, providerId?: int}>|null null if access could not be verified */
    public function searchLibrary(ServerAccount $account, string $query, bool $withProviderIds = false): ?array;
}
