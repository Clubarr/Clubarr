<?php

namespace App\Console\Commands;

use App\Services\Access\AccessRenewalRules;
use Illuminate\Console\Command;

class AccessRenewals extends Command
{
    protected $signature = 'clubarr:access-renewals {--limit=100 : Maximum candidates (1–500)} {--after=0 : Last membership ID}';

    protected $description = 'List due free renewal proposals without recording renewals or changing server rights';

    public function handle(AccessRenewalRules $renewals): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $after = filter_var($this->option('after'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($limit === false || $after === false) {
            $this->error('Invalid batch options.');

            return self::FAILURE;
        }

        $candidates = $renewals->dueCandidates(now()->getTimestamp(), $after, $limit);
        $this->line(json_encode(['mode' => 'preview', 'candidates' => $candidates], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
