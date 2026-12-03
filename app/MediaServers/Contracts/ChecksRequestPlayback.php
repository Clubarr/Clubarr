<?php

namespace App\MediaServers\Contracts;

use App\Models\MediaRequest;
use App\Models\ServerAccount;

interface ChecksRequestPlayback
{
    /** @param list<int> $imported episode numbers (0 for a film)
     * @return list<int>|null null when the member's library cannot be verified
     */
    public function playableRequestEpisodes(ServerAccount $account, MediaRequest $request, array $imported): ?array;
}
