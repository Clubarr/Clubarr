<?php

namespace App\Integrations;

use App\Models\MediaServer;
use App\Services\Audit;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Scheduled semantic probes, separate from incidental HTTP traffic. */
final class IntegrationHealthMonitor
{
    /** No credentials or fingerprints are sent to the browser. */
    public static function fingerprint(IntegrationProvider $provider, string $url, string $key): string
    {
        return 'clubarr:integration-probe:'.hash_hmac('sha256', serialize([$provider->value, rtrim($url, '/'), $key]), (string) config('app.key'));
    }

    /** @return array{status: string, last_success_at: ?int, last_failure_at: ?int, last_status: ?int, last_latency_ms: ?int}|null */
    public static function observation(IntegrationProvider $provider, string $url, string $key): ?array
    {
        $observation = Cache::get(self::fingerprint($provider, $url, $key));

        return is_array($observation) ? $observation : null;
    }

    /** @return list<array{id: string, provider: IntegrationProvider, url: string, key: string}> */
    public function targets(bool $includeServerConnections = true): array
    {
        $targets = [];
        foreach (array_keys(IntegrationProvider::globalApiOptions()) as $id) {
            $provider = IntegrationProvider::from($id);
            $credentials = IntegrationEngine::credentials($provider);
            if ($credentials !== null) {
                $targets[] = ['id' => 'global:'.$id, 'provider' => $provider] + $credentials;
            }
        }
        $settings = app(SiteSettings::class);
        if (Discord::fromSettings() !== null) {
            $targets[] = ['id' => 'global:discord', 'provider' => IntegrationProvider::Discord, 'url' => 'https://discord.com', 'key' => (string) $settings->get('discord_bot_token')];
        }
        if ($includeServerConnections) {
            foreach (MediaServer::query()->where('is_enabled', true)->get() as $server) {
                foreach (['movie' => IntegrationProvider::Radarr, 'tv' => IntegrationProvider::Sonarr] as $kind => $provider) {
                    $connection = IntegrationEngine::arrConnection($server, $kind) ?? [];
                    if (empty($connection['url']) || empty($connection['key']) || empty($connection['profile']) || empty($connection['root'])) {
                        continue;
                    }
                    $targets[] = ['id' => 'arr:'.$server->id.':'.$kind, 'provider' => $provider, 'url' => (string) $connection['url'], 'key' => (string) $connection['key']];
                }
            }
        }

        return $targets;
    }

    public function run(bool $includeServerConnections = true): void
    {
        $seen = [];
        foreach ($this->targets($includeServerConnections) as $target) {
            $fingerprint = self::fingerprint($target['provider'], $target['url'], $target['key']);
            if (isset($seen[$fingerprint])) {
                continue;
            }
            $seen[$fingerprint] = true;
            $this->probe($target);
        }
    }

    /** @param array{id: string, provider: IntegrationProvider, url: string, key: string} $target */
    public function probe(array $target): ?bool
    {
        ['provider' => $provider, 'url' => $url, 'key' => $key] = $target;
        $fingerprint = self::fingerprint($provider, $url, $key);

        $result = Cache::lock($fingerprint.':lock', 120)->get(function () use ($provider, $url, $key, $fingerprint) {
            $before = self::observation($provider, $url, $key);
            $started = hrtime(true);
            $status = null;
            try {
                if ($provider === IntegrationProvider::Discord) {
                    $discord = Discord::fromSettings();
                    if ($discord === null) {
                        return null;
                    }
                    IntegrationEngine::testDiscord($discord);
                } else {
                    IntegrationEngine::testGlobal($provider, $url, $key);
                }
                $ok = true;
            } catch (IntegrationUnavailable) {
                return null; // a local cooldown is not a new remote observation
            } catch (Throwable $error) {
                $ok = false;
                $code = (int) $error->getCode();
                $status = $code >= 400 && $code <= 599 ? $code : null;
            }
            $now = now()->getTimestamp();
            $observation = [
                'status' => $ok ? 'ok' : 'fail',
                'last_success_at' => $ok ? $now : ($before['last_success_at'] ?? null),
                'last_failure_at' => $ok ? ($before['last_failure_at'] ?? null) : $now,
                'last_status' => $status,
                'last_latency_ms' => (int) round((hrtime(true) - $started) / 1e6),
            ];
            Cache::put($fingerprint, $observation, now()->addDays(7));
            if ($before !== null && $before['status'] !== $observation['status']) {
                Audit::log($ok ? 'integration.health_recovered' : 'integration.health_failed', null, ['provider' => $provider->value, 'endpoint' => IntegrationHealth::origin($url)]);
            }

            return ['ok' => $ok];
        });

        return is_array($result) ? $result['ok'] : null;
    }
}
