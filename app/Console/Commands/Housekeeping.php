<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\InactivityAutomation;
use App\Services\Jobs\JobHistory;
use App\Services\Retention;
use App\Services\SiteSettings;
use Illuminate\Console\Command;

/**
 * Daily, when turned on under Settings → Automation:
 * - inactive members (nothing watched for the set days) get a mail a week
 *   before, then are paused, which frees their seat;
 * - users on the servers are deleted the set days after access ended (the
 *   Clubarr account stays, so a new invitation can bring them back);
 * - old data is removed as set (see Retention).
 */
class Housekeeping extends Command
{
    protected $signature = 'clubarr:housekeeping';

    protected $description = 'Pause inactive members and clean up after ended access';

    public function handle(InactivityAutomation $automation, AccessManager $access): int
    {
        $settings = app(SiteSettings::class);
        $counts = $automation->run();
        $this->info("Inactive: warned {$counts['warned']}, paused {$counts['paused']}.");

        $cleanup = (int) $settings->get('cleanup_days');
        if ($cleanup > 0) {
            $removed = 0;
            User::members()->whereNotNull('access_expires_at')->where('access_expires_at', '<', now()->subDays($cleanup))
                ->whereHas('serverAccounts')->each(function (User $user) use ($access, &$removed) {
                    if ($access->removeAll($user) === []) {
                        Audit::log('member.cleaned_up', $user, [], null);
                        $removed++;
                    }
                });
            $this->info("Cleaned up {$removed}.");
        }

        JobHistory::prune();
        $cleaned = app(Retention::class)->run();
        if ($cleaned !== []) {
            $this->info('Old data removed: '.json_encode($cleaned).'.');
        }

        return self::SUCCESS;
    }
}
