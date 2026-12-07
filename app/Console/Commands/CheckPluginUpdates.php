<?php

namespace App\Console\Commands;

use App\Plugins\Marketplace;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Once a day: tells the admins (audit log and alert channels) about each new plugin version, once per version. Never installs. */
class CheckPluginUpdates extends Command
{
    protected $signature = 'clubarr:plugin-updates';

    protected $description = 'Check plugin sources for updates to installed plugins';

    public function handle(Marketplace $marketplace): int
    {
        foreach ($marketplace->updates() as $update) {
            if (Cache::add('clubarr:plugin-update-told:'.$update['id'].':'.$update['latest'], true, now()->addDays(60))) {
                Audit::log('plugin.update_available', null, ['plugin' => $update['id'], 'version' => $update['latest'], 'current' => $update['installed'], 'source' => $update['source']]);
            }
        }

        return self::SUCCESS;
    }
}
