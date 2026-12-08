<?php

namespace App\Integrations;

use App\Models\MediaServer;
use App\Models\User;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;

/** Read-only snapshot of configured connections. Never makes network calls. */
final class IntegrationOverview
{
    /** @return list<array<string, mixed>> */
    public static function for(User $admin): array
    {
        $rows = [];
        $settings = app(SiteSettings::class);
        $canSeeServers = AdminRole::can($admin, Permission::SERVERS);
        $servers = $canSeeServers ? MediaServer::query()->orderBy('name')->orderBy('id')->get() : collect();
        foreach (IntegrationProvider::cases() as $provider) {
            $type = $provider->mediaType();
            if ($type !== null) {
                if (! $canSeeServers) {
                    continue;
                }
                $matching = $servers->filter(fn (MediaServer $server) => $server->type === $type);
                foreach ($matching as $server) {
                    $rows[] = self::row($provider, 'media:'.$server->id, $server->name, $server->url, $server->name, $server->is_enabled ? 'configured' : 'disabled',
                        route('filament.admin.studio.servers.edit', $server), [$server->url]);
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
                    route('filament.admin.studio.discord'), ['https://discord.com/api/v10']);

                continue;
            }
            $credentials = IntegrationEngine::credentials($provider);
            $base = $credentials['url'] ?? '';
            $bases = match ($provider) {
                IntegrationProvider::Seerr => [rtrim($base, '/').'/api/v1'],
                IntegrationProvider::Sonarr, IntegrationProvider::Radarr => [$base, rtrim($base, '/').'/api/v3'],
                default => [$base],
            };
            $rows[] = self::row($provider, 'global:'.$provider->value, $provider->label(), $base, $provider->label(), $credentials === null ? 'unconfigured' : 'configured', null, $bases);
        }
        foreach ($servers as $server) {
            foreach (['movie' => IntegrationProvider::Radarr, 'tv' => IntegrationProvider::Sonarr] as $kind => $provider) {
                $connection = $server->request_settings[$kind] ?? [];
                $base = (string) ($connection['url'] ?? '');
                if ($base === '' || empty($connection['key']) || empty($connection['profile']) || empty($connection['root'])) {
                    continue;
                }
                $rows[] = self::row($provider, 'arr:'.$server->id.':'.$kind, $provider->label().' · '.$server->name, $base, $provider->label(), $server->is_enabled ? 'configured' : 'disabled',
                    route('filament.admin.studio.requests.settings', ['server' => $server->id]), [rtrim($base, '/').'/api/v3']);
            }
        }

        return $rows;
    }

    /** @param list<string> $bases
     * @return array<string, mixed>
     */
    private static function row(IntegrationProvider $provider, string $id, string $name, string $url, string $healthName, string $configuration, ?string $settingsUrl, array $bases): array
    {
        $observation = $configuration === 'configured' ? IntegrationHealth::observation($healthName, $url) : null;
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

        return [
            'id' => $id,
            'provider' => $provider->value,
            'name' => $name,
            'endpoint' => IntegrationHealth::origin($url),
            'status' => $status,
            'last_success_at' => $lastSuccess,
            'last_failure_at' => $lastFailure,
            'last_status' => $observation['last_status'] ?? null,
            'latency_ms' => $observation['last_latency_ms'] ?? null,
            'capabilities' => $provider->capabilities(),
            'circuits' => $circuits,
            'settings_url' => $settingsUrl,
            'select_provider' => $settingsUrl === null ? $provider->value : null,
        ];
    }
}
