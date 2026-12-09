<?php

namespace App\Console\Commands;

use App\Analytics\TracearrEventHints;
use App\Integrations\IntegrationEngine;
use App\Integrations\IntegrationProvider;
use App\MediaServers\ServerHttp;
use App\Models\MediaServer;
use App\Services\SiteSettings;
use CurlHandle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Bounded server-side SSE window; polling remains the authoritative fallback. */
final class TracearrEvents extends Command
{
    protected $signature = 'clubarr:tracearr-events';

    protected $description = 'Listen briefly for Tracearr v2 lifecycle refresh hints';

    public function handle(): int
    {
        if (app(SiteSettings::class)->get('tracearr_events_enabled') !== '1' || Cache::has(TracearrEventHints::RETRY) || ! extension_loaded('curl')) {
            return self::SUCCESS;
        }
        $credentials = IntegrationEngine::credentials(IntegrationProvider::Tracearr);
        $ids = MediaServer::query()->where('is_enabled', true)->where('monitoring_source', '!=', 'native')->whereNotNull('tracearr_server_id')->pluck('tracearr_server_id')->all();
        if ($credentials === null || $ids === []) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('clubarr:activity:tracearr:listener', 60);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $this->listen($credentials['url'], $credentials['key'], $ids);
        } catch (Throwable) {
            Cache::put(TracearrEventHints::STATUS, 'unavailable', 180);
            Cache::put(TracearrEventHints::RETRY, true, 120);
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }

    /** @param list<string> $ids */
    private function listen(string $url, string $key, array $ids): void
    {
        $hints = new TracearrEventHints($ids);
        $url = ServerHttp::checkedBase($url).'/api/v2/public/events?'.http_build_query(['types' => 'stream.started,stream.updated,stream.stopped,server.health']);
        $curl = curl_init($url);
        if ($curl === false) {
            return;
        }
        $retry = 0;
        try {
            curl_setopt_array($curl, [
                CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$key, 'Accept: text/event-stream', 'User-Agent: Clubarr/'.config('clubarr.version')],
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 45,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $header) use (&$retry): int {
                    if (preg_match('/^Retry-After:\s*(\d+)\s*$/iD', trim($header), $match) === 1) {
                        $retry = min(900, (int) $match[1]);
                    }

                    return strlen($header);
                },
                CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $chunk) use ($hints): int {
                    if (curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 200 || ! str_starts_with(strtolower((string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE)), 'text/event-stream')) {
                        return 0;
                    }
                    $hints->feed($chunk);

                    return strlen($chunk);
                },
            ]);
            curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $error = curl_errno($curl);
            $healthy = $hints->ready() && $status === 200 && in_array($error, [0, CURLE_OPERATION_TIMEDOUT], true);
            Cache::put(TracearrEventHints::STATUS, $healthy ? 'observed' : 'unavailable', 180);
            if (! $healthy) {
                Cache::put(TracearrEventHints::RETRY, true, max($retry, in_array($status, [401, 403, 404, 501], true) ? 300 : 120));
            }
        } finally {
            curl_close($curl);
        }
    }
}
