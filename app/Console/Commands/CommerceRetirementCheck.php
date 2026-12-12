<?php

namespace App\Console\Commands;

use App\Services\CommerceRetirementGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Read-only inventory of legacy data, with no dependency on the removed runtime. */
final class CommerceRetirementCheck extends Command
{
    protected $signature = 'clubarr:commerce-retirement-check {--json : Output machine-readable aggregate counts}';

    protected $description = 'Check legacy Commerce data before retirement';

    public function handle(CommerceRetirementGuard $guard): int
    {
        try {
            $report = $guard->inventory(DB::connection());
        } catch (Throwable) {
            $report = ['can_remove_runtime' => false, 'error' => 'Legacy inventory unavailable; do not remove the runtime.'];
        }

        $this->line(json_encode($report, JSON_THROW_ON_ERROR | ($this->option('json') ? 0 : JSON_PRETTY_PRINT)));

        return $report['can_remove_runtime'] ? self::SUCCESS : self::FAILURE;
    }
}
