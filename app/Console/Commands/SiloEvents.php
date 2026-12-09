<?php

namespace App\Console\Commands;

use App\Analytics\SiloEventHints;
use App\Enums\ServerType;
use App\Integrations\SiloEventSocket;
use App\MediaServers\ServerHttp;
use App\Models\MediaServer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class SiloEvents extends Command
{
    protected $signature = 'clubarr:silo-events';

    protected $description = 'Listen briefly for native Silo sessions refresh hints';

    public function handle(SiloEventSocket $socket): int
    {
        $servers = MediaServer::query()->where('type', ServerType::Silo)->where('is_enabled', true)->where('monitoring_source', '!=', 'tracearr')
            ->orderBy('id')->get()->filter(fn (MediaServer $server) => $server->setting('silo_events_enabled', false) === true && ! Cache::has(SiloEventHints::retryKey($server->id)))->values();
        if ($servers->isEmpty()) {
            return self::SUCCESS;
        }
        $server = $servers->get((int) (floor(now()->getTimestamp() / 60) % $servers->count()));
        if ($server === null) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('clubarr:activity:silo:listener', 90);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $http = new ServerHttp($server->url, ['Authorization' => 'Bearer '.$server->api_key], $server->name);
            $capabilities = $http->json('GET', '/api/v2/events/capabilities', retryRead: false);
            if (($capabilities['state'] ?? null) !== 'available' || ($capabilities['allowed'] ?? null) !== true
                || ($capabilities['declared_channels'] ?? null) !== true || ! is_array($capabilities['channels'] ?? null)
                || ! in_array('sessions', $capabilities['channels'], true)) {
                Cache::put(SiloEventHints::statusKey($server->id), 'unsupported', 600);
                Cache::put(SiloEventHints::retryKey($server->id), true, 300);

                return self::SUCCESS;
            }
            $ticket = $http->json('POST', '/api/v2/events/ws-ticket');
            if (($ticket['protocol'] ?? null) !== 'silo.events.v2' || ! is_string($ticket['ticket'] ?? null)) {
                Cache::put(SiloEventHints::statusKey($server->id), 'unavailable', 180);
                Cache::put(SiloEventHints::retryKey($server->id), true, 120);

                return self::SUCCESS;
            }
            $hints = new SiloEventHints($server->id);
            $socket->listen($server->url, $ticket['ticket'], $hints->message(...));
            Cache::put(SiloEventHints::statusKey($server->id), $hints->subscribed() ? 'observed' : 'unavailable', 180);
            if (! $hints->subscribed()) {
                Cache::put(SiloEventHints::retryKey($server->id), true, 120);
            }
        } catch (Throwable) {
            Cache::put(SiloEventHints::statusKey($server->id), 'unavailable', 180);
            Cache::put(SiloEventHints::retryKey($server->id), true, 120);
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
