<?php

namespace App\Console\Commands;

use App\Models\MediaServer;
use App\Models\ServerCheck;
use App\Services\NewOnServers;
use App\Services\ServerSync;
use Illuminate\Console\Command;
use Throwable;

/** Every 5 minutes: does each media server answer? A change is logged (and can be an alert). Also refreshes "New on the server". */
class CheckServers extends Command
{
    protected $signature = 'clubarr:check-servers';

    protected $description = 'Check that the media servers answer';

    public function handle(ServerSync $sync, NewOnServers $new): int
    {
        foreach (MediaServer::where('is_enabled', true)->get() as $server) {
            $start = microtime(true);
            try {
                $sync->check($server);
            } catch (Throwable $e) {
                ServerCheck::create(['media_server_id' => $server->id, 'up' => false, 'checked_at' => now(), 'response_ms' => $this->ms($start), 'error' => mb_substr($e->getMessage(), 0, 300)]);

                continue; // noted on the server by check()
            }
            ServerCheck::create(['media_server_id' => $server->id, 'up' => true, 'checked_at' => now(), 'response_ms' => $this->ms($start)]);
            $new->warm($server); // "New on the server" for the members' page
        }

        return self::SUCCESS;
    }

    private function ms(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }
}
