<?php

namespace App\Console\Commands;

use App\Services\PosterCache;
use Illuminate\Console\Command;

/** Hourly: expired cache entries out, and cached posters under their size limit. */
class PruneCache extends Command
{
    protected $signature = 'clubarr:prune-cache';

    protected $description = 'Remove expired cache entries and the oldest posters over the limit';

    public function handle(): int
    {
        $pruned = PosterCache::prune();
        $this->line('Clubarr: removed '.$pruned['expired'].' expired cache entries and '.$pruned['posters'].' posters over the limit.');

        return self::SUCCESS;
    }
}
