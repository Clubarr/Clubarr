<?php

namespace App\Integrations;

use App\Analytics\ActivityCollector;
use App\Analytics\SiloEventHints;
use App\Analytics\TracearrEventHints;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Support\Facades\Cache;

/** Read-only snapshot of configured connections. Never makes network calls. */
final class IntegrationOverview
{
    /** @return list<array<string, mixed>> */
    public static function for(User $admin): array
    {
        $rows = [];
        $sharedGroups = [];
        $settings = app(SiteSettings::class);
        $canSeeServers = AdminRole::can($admin, Permission::SERVERS);
        $servers = $canSeeServers ? MediaServer::query()->orderBy('name')->orderBy('id')->get() : collect();
        $canSeeLive = $canSeeServers && AdminRole::can($admin, Permission::STATISTICS_LIVE);
        $snapshot = $canSeeLive ? ActivityCollector::live() : null;
        $fresh = $snapshot !== null && ActivityCollector::fresh($snapshot);
        foreach (IntegrationProvider::cases() as $provider) {
            $type = $provider->mediaType();
            if ($type !== null) {
                if ($canSeeServers === false) {
                    continue;
                }
                $matching = $servers->filter(fn (MediaServer $server) => $server->type === $type);
                foreach ($matching as $server) {
                    $rows[] = self::row($provider, 'media:'.$server->id, $server->name, $server->url, $server->name, $server->is_enabled ? 'configured' : 'disabled',
                        route('filament.admin.studio.servers.edit', $server), [$server->url]) + ['monitoring' => ['policy' => $server->monitoring_source, 'mapped' => $server->tracearr_server_id !== null]
                            + ($snapshot === null ? ['state' => 'restricted', 'source' => null, 'streams' => null, 'fallback' => false] : ActivityCollector::observation($server, $snapshot, $fresh)),
                            'siloEvents' => $server->type->value === 'silo' ? ['enabled' => $server->setting('silo_events_enabled', false) === true, 'state' => Cache::get(SiloEventHints::statusKey($server->id), 'not_observed'), 'last_signal_at' => Cache::get(SiloEventHints::signalKey($server->id))] : null];
                }
                if ($matching->isEmpty()) {
                    $rows[] = self::row($provider, 'missing:'.$provider->value, $provider->label(), '', $provider->label(), 'unconfigured',
                        route('filament.admin.studio.servers'), []);
                }

                continue;
            }
            if ($provider === IntegrationProvider::Discord) {
                $configured = filled($settings->get('discord_client_id')) && filled($settings->get('discord_client_secret')) && filled($settings->get('discord_bot_token'));
                $rows[] = self::row($provider, 'global:discord', 'Discord', $configured ? 'https://discord.com' : '', 'Discord', $configured ? 'configured' : 'unconfigured',
                    route('filament.admin.studio.discord'), ['https://discord.com/api/v10'], probe: $configured ? IntegrationHealthMonitor::observation($provider, 'https://discord.com', (string) $settings->get('discord_bot_token')) : null)
                    + ['probe_id' => $configured ? 'global:discord' : null];

                continue;
            }
            $credentials = IntegrationEngine::credentials($provider);
            $base = $credentials['url'] ?? '';
            $bases = match ($provider) {
                IntegrationProvider::Seerr => [rtrim($base, '/').'/api/v1'],
                IntegrationProvider::Sonarr, IntegrationProvider::Radarr => [$base, rtrim($base, '/').'/api/v3'],
                default => [$base],
            };
            $row = self::row($provider, 'global:'.$provider->value, $provider->label(), $base, $provider->label(), $credentials === null ? 'unconfigured' : 'configured', null, $bases,
                probe: $credentials === null ? null : IntegrationHealthMonitor::observation($provider, $base, $credentials['key']))
                + ['probe_id' => $credentials === null ? null : 'global:'.$provider->value];
            if ($provider === IntegrationProvider::Tracearr) {
                $row['events'] = ['enabled' => $settings->get('tracearr_events_enabled') === '1', 'state' => Cache::get(TracearrEventHints::STATUS, 'not_observed'), 'last_signal_at' => Cache::get(TracearrEventHints::LAST_SIGNAL)];
            }
            $rows[] = $row;
        }
        foreach ($servers as $server) {
            foreach (['movie' => IntegrationProvider::Radarr, 'tv' => IntegrationProvider::Sonarr] as $kind => $provider) {
                $connection = IntegrationEngine::arrConnection($server, $kind) ?? [];
                $base = (string) ($connection['url'] ?? '');
                if ($base === '' || empty($connection['key']) || empty($connection['profile']) || empty($connection['root'])) {
                    continue;
                }
                $id = 'arr:'.$server->id.':'.$kind;
                $key = (string) $connection['key'];
                $fingerprint = IntegrationHealthMonitor::fingerprint($provider, $base, $key);
                $group = $server->is_enabled ? ($sharedGroups[$fingerprint] ??= $id) : $id;
                $rows[] = self::row($provider, $id, $provider->label().' · '.$server->name, $base, $provider->label(), $server->is_enabled ? 'configured' : 'disabled',
                    route('filament.admin.studio.requests.settings', ['server' => $server->id, 'type' => $kind]).'#request-connection', [rtrim($base, '/').'/api/v3'],
                    probe: $server->is_enabled ? IntegrationHealthMonitor::observation($provider, $base, $key) : null)
                    + ['shared_group' => $group, 'scope_name' => $server->name, 'probe_id' => $server->is_enabled ? $id : null,
                        'remove_url' => route('filament.admin.studio.requests.save', $server), 'remove_type' => $kind];
            }
        }

        if (AdminRole::can($admin, Permission::PLUGINS)) {
            foreach (PluginIntegrations::connections() as $connection) {
                $base = $connection->base();
                [$vendor, $name] = explode('/', $connection->plugin, 2);
                $row = self::row($connection->id, $connection->id, $connection->adapter->label, $base ?? '', $connection->id, $base === null ? 'unconfigured' : 'configured',
                    route('filament.admin.studio.plugins.show', ['vendor' => $vendor, 'name' => $name]), $base === null ? [] : [$base], $connection->capabilities());
                $rows[] = $row + ['plugin' => $connection->plugin, 'test_url' => $base === null ? null : route('filament.admin.studio.integrations.plugin-test', [
                    'vendor' => $vendor, 'name' => $name, 'adapter' => $connection->adapter->key,
                ])];
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $bases
     * @param  list<string>  $capabilities
     * @param  array{status: string, last_success_at: ?int, last_failure_at: ?int, last_status: ?int, last_latency_ms: ?int}|null  $probe
     * @return array<string, mixed>
     */
    private static function row(IntegrationProvider|string $provider, string $id, string $name, string $url, string $healthName, string $configuration, ?string $settingsUrl, array $bases, array $capabilities = [], ?array $probe = null): array
    {
        $observation = $configuration === 'configured' ? ($probe ?? IntegrationHealth::observation($healthName, $url)) : null;
        $lastSuccess = $observation['last_success_at'] ?? null;
        $lastFailure = $observation['last_failure_at'] ?? null;
        $last = max($lastSuccess ?? 0, $lastFailure ?? 0);
        $status = $configuration !== 'configured' ? $configuration : ($observation['status'] ?? 'unknown');
        if ($status === 'ok' && $last < now()->getTimestamp() - 900) {
            $status = 'stale';
        }
        $circuits = [];
        if ($configuration === 'configured') {
            foreach ($bases as $base) {
                $circuits[] = ReadResilience::diagnostics($healthName, $base);
            }
        }

        $providerId = $provider instanceof IntegrationProvider ? $provider->value : $provider;

        return [
            'id' => $id,
            'provider' => $providerId,
            'name' => $name,
            'endpoint' => IntegrationHealth::origin($url),
            'status' => $status,
            'last_success_at' => $lastSuccess,
            'last_failure_at' => $lastFailure,
            'last_status' => $observation['last_status'] ?? null,
            'probe_at' => $probe === null ? null : $last,
            'latency_ms' => $observation['last_latency_ms'] ?? null,
            'capabilities' => $provider instanceof IntegrationProvider ? $provider->capabilities() : $capabilities,
            'circuits' => $circuits,
            'settings_url' => $settingsUrl,
            'select_provider' => $settingsUrl === null && $provider instanceof IntegrationProvider ? $providerId : null,
        ];
    }
}
