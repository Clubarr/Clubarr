<?php

namespace App\Http\Controllers;

use App\Analytics\ActivityCollector;
use App\Analytics\MonitoringSource;
use App\Analytics\SiloEventHints;
use App\Analytics\TracearrEventHints;
use App\Analytics\TracearrServerMapping;
use App\Enums\ServerType;
use App\Integrations\ArrRequests;
use App\Integrations\InboundWebhook;
use App\Integrations\IntegrationEngine;
use App\Integrations\IntegrationHealthMonitor;
use App\Integrations\IntegrationOverview;
use App\Integrations\IntegrationProvider;
use App\Integrations\PluginIntegrations;
use App\Integrations\Tracearr;
use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\MediaServerDashboard;
use App\Services\ServerSync;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudioConnectionsController
{
    public function integrations(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::INTEGRATIONS), 403);
        $settings = app(SiteSettings::class);

        return Inertia::render('IntegrationSettings', StudioLayout::for($admin, 'integrations') + [
            'integrationOverview' => IntegrationOverview::for($admin),
            'webhookSettings' => AdminRole::full($admin) ? collect(InboundWebhook::PROVIDERS)->map(fn (string $provider) => [
                'provider' => $provider,
                'mode' => $settings->get('inbound_'.$provider.'_mode'),
                'enabled' => InboundWebhook::secret($provider) !== null,
                'endpoint' => url('/api/integrations/'.$provider.'/webhook'),
                'save_url' => route('filament.admin.studio.integrations.webhook-save', ['provider' => $provider]),
            ])->all() : null,
            'webhookHistory' => AdminRole::full($admin) ? AuditLog::query()->where('action', 'integration.webhook_received')->latest('id')->limit(30)->get()
                ->map(fn (AuditLog $entry) => [
                    'id' => $entry->id, 'at' => $entry->created_at->toIso8601String(),
                    'provider' => $entry->meta['provider'] ?? null, 'event' => $entry->meta['event'] ?? null,
                    'title_id' => $entry->meta['title_id'] ?? null,
                ])->all() : [],
            'selectedTab' => $request->query('tab') === 'webhooks' && AdminRole::full($admin) ? 'webhooks' : 'connections',
            'connections' => collect(IntegrationProvider::globalApiOptions())->map(fn ($name, $id) => [
                'id' => $id, 'name' => $name, 'url' => (string) $settings->get($id.'_url'),
                'configured' => filled($settings->get($id.'_url')) && filled($settings->get($id.'_api_key')),
                'eventsEnabled' => $id === 'tracearr' && $settings->get('tracearr_events_enabled') === '1',
                'saveUrl' => route('filament.admin.studio.integrations.save', ['provider' => $id]),
            ])->values(),
            'discordUrl' => route('filament.admin.studio.discord'),
            'checkUrl' => route('filament.admin.studio.integrations.check'),
            'addMediaUrl' => AdminRole::can($admin, Permission::SERVERS) ? route('filament.admin.studio.servers.new') : null,
            'selected' => $request->string('provider')->value(),
        ]);
    }

    public function saveInboundWebhook(Request $request, string $provider): RedirectResponse
    {
        abort_unless(AdminRole::full(), 403);
        abort_unless(in_array($provider, InboundWebhook::PROVIDERS, true), 404);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['environment', 'managed', 'disabled'])],
            'token' => ['required_if:mode,managed', 'nullable', 'string', 'regex:/^[A-Za-z0-9_-]{32,128}$/D'],
        ]);
        app(SiteSettings::class)->set([
            'inbound_'.$provider.'_secret' => $data['mode'] === 'managed' ? $data['token'] : '',
            'inbound_'.$provider.'_mode' => $data['mode'],
        ]);
        Audit::log('integration.webhook_configured', null, ['provider' => $provider, 'mode' => $data['mode']]);
        Inertia::flash('notice', __('Inbound webhook settings saved.'));

        return to_route('filament.admin.studio.integrations', ['tab' => 'webhooks']);
    }

    public function testPluginIntegration(string $vendor, string $name, string $adapter): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::INTEGRATIONS) && AdminRole::can(null, Permission::PLUGINS), 403);
        $connection = PluginIntegrations::connection('plugin:'.$vendor.'/'.$name.':'.$adapter);
        abort_if($connection === null || $connection->base() === null, 404);
        try {
            $connection->probe();
        } catch (MediaServerException) {
            throw ValidationException::withMessages(['plugin_probe' => __('The plugin integration could not be reached or rejected the test. Check its configuration and cooldown.')]);
        }
        Inertia::flash('notice', __('Plugin integration connection works.'));

        return to_route('filament.admin.studio.integrations');
    }

    public function checkIntegration(Request $request, IntegrationHealthMonitor $monitor): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::INTEGRATIONS), 403);
        $data = $request->validate(['target' => ['required', 'string', 'max:100']]);
        $includeServers = AdminRole::can(null, Permission::SERVERS);
        if ($data['target'] === 'all') {
            Artisan::queue('clubarr:check-integrations', $includeServers ? [] : ['--global-only' => true]);
            Inertia::flash('notice', __('Service connection checks queued.'));

            return to_route('filament.admin.studio.integrations');
        }
        $target = collect($monitor->targets($includeServers))->firstWhere('id', $data['target']);
        abort_if($target === null, 404);
        $ok = $monitor->probe($target);
        if ($ok !== true) {
            throw ValidationException::withMessages(['probe' => $ok === false ? __('Connection check failed. Check the address, provider and API key.') : __('A connection check is already running or cooling down.')]);
        }
        Inertia::flash('notice', __('Connection works.'));

        return to_route('filament.admin.studio.integrations');
    }

    public function saveIntegration(Request $request, string $provider): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::INTEGRATIONS), 403);
        abort_unless(array_key_exists($provider, IntegrationProvider::globalApiOptions()), 404);
        $data = $request->validate([
            'url' => ['nullable', 'url:http,https', 'max:255'], 'api_key' => ['nullable', 'string', 'max:500'],
            'test' => ['boolean'],
            'events_enabled' => ['sometimes', 'boolean'],
        ]);
        $settings = app(SiteSettings::class);
        $url = (string) ($data['url'] ?? '');
        $key = (string) ($data['api_key'] ?? '');
        $test = (bool) ($data['test'] ?? false);
        if ($url === '' && ! $test) {
            if (in_array($provider, ['radarr', 'sonarr'], true)) {
                $type = $provider === 'radarr' ? 'movie' : 'tv';
                if (MediaServer::query()->whereNotNull('request_settings')->get()->contains(fn (MediaServer $server) => ($server->request_settings[$type]['integration'] ?? null) === $provider)) {
                    throw ValidationException::withMessages(['url' => __('Remove linked request connections before removing this integration.')]);
                }
            }
            if ($provider === 'tracearr' && MediaServer::query()->where('is_enabled', true)->where('monitoring_source', 'tracearr')->exists()) {
                throw ValidationException::withMessages(['url' => __('Change Tracearr-only media servers to another monitoring source before removing Tracearr.')]);
            }
            if ($provider === 'seerr' && $settings->get('request_provider') === 'seerr') {
                throw ValidationException::withMessages(['url' => __('Choose another shared request source before removing Seerr.')]);
            }
            $settings->set([$provider.'_url' => '', $provider.'_api_key' => '']);
        } else {
            try {
                $url = ServerHttp::checkedBase($url);
                if ($key === '' && $url === rtrim((string) $settings->get($provider.'_url'), '/')) {
                    $key = (string) $settings->get($provider.'_api_key');
                }
                if ($key === '') {
                    throw ValidationException::withMessages(['api_key' => __('Enter the key for this address.')]);
                }
                IntegrationEngine::testGlobal(IntegrationProvider::from($provider), $url, $key);
            } catch (MediaServerException $error) {
                throw ValidationException::withMessages(['url' => $error->getMessage()]);
            }

            if (! $test) {
                $settings->set([$provider.'_url' => $url, $provider.'_api_key' => $key]);
            }
        }

        if (! $test) {
            if ($provider === 'tracearr') {
                if (array_key_exists('events_enabled', $data) || $url === '') {
                    $settings->set(['tracearr_events_enabled' => $url !== '' && ! empty($data['events_enabled']) ? '1' : '0']);
                }
                foreach ([ActivityCollector::LIVE, TracearrEventHints::DIRTY, TracearrEventHints::STATUS, TracearrEventHints::LAST_SIGNAL, TracearrEventHints::RETRY, 'clubarr:tracearr:plays', 'clubarr:watch:year', 'clubarr:tracearr:now', 'clubarr:admin-live-playback', 'clubarr:admin-live-servers', 'clubarr:admin-live-last-success'] as $cacheKey) {
                    Cache::forget($cacheKey);
                }
            }
            Audit::log('integration.updated', null, ['provider' => $provider, 'enabled' => $url !== '']);
        }
        Inertia::flash('notice', $test ? __('Connection works.') : __('Integration settings saved.'));

        return to_route('filament.admin.studio.integrations', ['provider' => $provider]);
    }

    public function requestSettings(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::INTEGRATIONS), 403);
        $settings = app(SiteSettings::class);

        return Inertia::render('RequestSettings', StudioLayout::for($admin, 'request-settings') + [
            'expiryDays' => (int) $settings->get('request_expiry_days'),
            'selectedServer' => $request->integer('server'),
            'selectedType' => $request->query('type') === 'tv' ? 'tv' : 'movie',
            'queueUrl' => route('filament.admin.studio.requests.queue'),
            'policyUrl' => route('filament.admin.studio.requests.policy'),
            'sourcesUrl' => route('filament.admin.studio.requests.sources'),
            'sources' => [
                'provider' => $settings->get('request_provider'),
                'movie' => (int) $settings->get('request_movie_server') ?: null,
                'tv' => (int) $settings->get('request_tv_server') ?: null,
            ],
            'servers' => MediaServer::query()->orderBy('name')->get()->map(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'enabled' => $server->is_enabled,
                'saveUrl' => route('filament.admin.studio.requests.save', $server),
                'optionsUrl' => route('filament.admin.studio.requests.options', $server),
                'connections' => collect(['movie' => 'radarr', 'tv' => 'sonarr'])->map(function ($provider, $type) use ($server, $settings) {
                    $saved = $server->request_settings[$type] ?? [];
                    $globalUrl = rtrim((string) $settings->get($provider.'_url'), '/');
                    $globalKey = (string) $settings->get($provider.'_api_key');
                    $integrationUrl = $globalUrl !== '' && $globalKey !== '' ? $globalUrl : null;

                    return [
                        'enabled' => $saved !== [], 'url' => $saved['url'] ?? $globalUrl,
                        'integrationUrl' => $integrationUrl,
                        'usesIntegration' => ($saved['integration'] ?? null) === $provider || ($integrationUrl !== null && ($saved === [] || (($saved['url'] ?? null) === $globalUrl && ($saved['key'] ?? null) === $globalKey))),
                        'root' => $saved['root'] ?? '', 'profile' => $saved['profile'] ?? null,
                    ];
                }),
            ]),
        ]);
    }

    public function saveRequestPolicy(Request $request): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::INTEGRATIONS), 403);
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:90']]);
        app(SiteSettings::class)->set(['request_expiry_days' => (string) $data['days']]);
        Audit::log('request.policy_updated', null, ['days' => (int) $data['days']]);
        Inertia::flash('notice', __('Request deadline saved.'));

        return to_route('filament.admin.studio.requests.settings');
    }

    public function saveRequestSources(Request $request): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::INTEGRATIONS), 403);
        $data = $request->validate([
            'provider' => ['required', Rule::in(['auto', 'arr', 'seerr'])],
            'movie' => ['nullable', 'integer', 'min:1'],
            'tv' => ['nullable', 'integer', 'min:1'],
        ]);
        foreach (['movie', 'tv'] as $type) {
            if (! empty($data[$type])) {
                $server = MediaServer::query()->where('is_enabled', true)->find($data[$type]);
                if ($server === null || ArrRequests::forServer($server, $type) === null) {
                    throw ValidationException::withMessages([$type => __('Choose an enabled and configured connection.')]);
                }
            }
        }
        app(SiteSettings::class)->set([
            'request_provider' => $data['provider'],
            'request_movie_server' => (string) ($data['movie'] ?? ''),
            'request_tv_server' => (string) ($data['tv'] ?? ''),
        ]);
        Audit::log('request.sources_updated', null, ['provider' => $data['provider']]);
        Inertia::flash('notice', __('Shared request source saved.'));

        return to_route('filament.admin.studio.requests.settings');
    }

    public function requestOptions(Request $request, MediaServer $server): JsonResponse
    {
        abort_unless(AdminRole::can(null, Permission::INTEGRATIONS), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(['movie', 'tv'])],
            'url' => [Rule::requiredIf(! $request->boolean('use_integration')), 'nullable', 'url:http,https', 'max:255'], 'key' => ['nullable', 'string', 'max:500'],
            'use_integration' => ['sometimes', 'boolean'],
        ]);
        try {
            [$url, $key] = $this->arrCredentials($server, $data);

            return response()->json((new ArrRequests($data['type'], $url, $key))->options())->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException $error) {
            return response()->json(['message' => __('Could not read the connection. Check the address and API key.')], 422);
        }
    }

    public function saveRequestConnection(Request $request, MediaServer $server): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::INTEGRATIONS), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(['movie', 'tv'])], 'enabled' => ['required', 'boolean'],
            'url' => [Rule::requiredIf($request->boolean('enabled') && ! $request->boolean('use_integration')), 'nullable', 'url:http,https', 'max:255'],
            'use_integration' => ['sometimes', 'boolean'],
            'key' => ['nullable', 'string', 'max:500'],
            'profile' => ['required_if:enabled,true', 'nullable', 'integer', 'min:1'],
            'root' => ['required_if:enabled,true', 'nullable', 'string', 'max:1024'],
            'return_to_integrations' => ['sometimes', 'boolean'],
        ]);
        $connections = $server->request_settings ?? [];
        $type = $data['type'];

        if ($data['enabled']) {
            try {
                [$url, $key] = $this->arrCredentials($server, $data);
                IntegrationEngine::testGlobal($type === 'movie' ? IntegrationProvider::Radarr : IntegrationProvider::Sonarr, $url, $key);
                $options = (new ArrRequests($type, $url, $key))->options();
            } catch (MediaServerException) {
                throw ValidationException::withMessages(['url' => __('Could not read the connection. Check the address and API key.')]);
            }
            if (! in_array((int) $data['profile'], array_column($options['profiles'], 'id'), true) || ! in_array($data['root'], $options['roots'], true)) {
                throw ValidationException::withMessages(['profile' => __('Choose a profile and root folder from this connection.')]);
            }
            $connections[$type] = (! empty($data['use_integration']) ? ['integration' => $type === 'movie' ? 'radarr' : 'sonarr'] : ['url' => $url, 'key' => $key])
                + ['profile' => (int) $data['profile'], 'root' => $data['root']];
        } else {
            if (! empty($data['return_to_integrations'])) {
                abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
                if ((int) app(SiteSettings::class)->get('request_'.$type.'_server') === $server->id) {
                    throw ValidationException::withMessages(['connection' => __('Choose another shared request source before removing this connection.')]);
                }
            }
            unset($connections[$type]);
        }
        $server->update(['request_settings' => $connections ?: null]);
        Audit::log('request.connection_updated', $server, ['type' => $type, 'enabled' => (bool) $data['enabled']]);
        Inertia::flash('notice', __('Request connection saved.'));

        return to_route(! empty($data['return_to_integrations']) ? 'filament.admin.studio.integrations' : 'filament.admin.studio.requests.settings');
    }

    /** @return array{string, string} */
    private function arrCredentials(MediaServer $server, array $data): array
    {
        if (! empty($data['use_integration'])) {
            $provider = $data['type'] === 'movie' ? 'radarr' : 'sonarr';
            $settings = app(SiteSettings::class);
            $address = (string) $settings->get($provider.'_url');
            $secret = (string) $settings->get($provider.'_api_key');
            if ($address === '' || $secret === '') {
                throw new MediaServerException(__('Enter an API key.'));
            }

            return [ServerHttp::checkedBase($address), $secret];
        }

        $url = ServerHttp::checkedBase((string) $data['url']);
        $key = (string) ($data['key'] ?? '');
        if ($key === '') {
            $saved = IntegrationEngine::arrConnection($server, $data['type']) ?? [];
            $provider = $data['type'] === 'movie' ? 'radarr' : 'sonarr';
            $settings = app(SiteSettings::class);
            if ($url === ($saved['url'] ?? null)) {
                $key = (string) $saved['key'];
            } elseif ($url === rtrim((string) $settings->get($provider.'_url'), '/')) {
                $key = (string) $settings->get($provider.'_api_key');
            }
        }
        if ($key === '') {
            throw new MediaServerException(__('Enter an API key.'));
        }

        return [$url, $key];
    }

    public function serverDashboard(Request $request, MediaServer $server, MediaServerDashboard $dashboard): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::SERVERS), 403);

        return Inertia::render('MediaServerDashboard', StudioLayout::for($admin, 'servers') + $dashboard->for($admin, $server));
    }

    public function tracearrOptions(Request $request, TracearrServerMapping $mapping, ?MediaServer $server = null): JsonResponse
    {
        abort_unless(AdminRole::can($request->user(), Permission::SERVERS), 403);
        $data = $request->validate(['type' => [$server === null ? 'required' : 'nullable', Rule::enum(ServerType::class)]]);
        $type = $server->type ?? ServerType::from($data['type']);
        $client = Tracearr::fromSettings();
        if ($client === null) {
            return response()->json(['configured' => false, 'servers' => []])->header('Cache-Control', 'private, no-store');
        }
        try {
            $options = $mapping->options($client, $type, $server);
        } catch (MediaServerException) {
            return response()->json(['message' => __('Tracearr server discovery is unavailable.')], 503)->header('Cache-Control', 'private, no-store');
        }

        return response()->json(['configured' => true, 'servers' => $options])->header('Cache-Control', 'private, no-store');
    }

    public function editServer(Request $request, ?MediaServer $server = null): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::SERVERS), 403);

        return Inertia::render('MediaServerSettings', StudioLayout::for($admin, 'servers') + [
            'types' => ServerType::options(),
            'server' => $server?->only(['name', 'url', 'public_url', 'type', 'is_enabled', 'capacity', 'monitoring_source', 'tracearr_server_id']),
            'saveUrl' => $server === null ? route('filament.admin.studio.servers.save') : route('filament.admin.studio.servers.update', $server),
            'serverId' => $server?->id,
            'siloSessionControl' => $server?->setting('silo_session_control', false) === true,
            'siloEventsEnabled' => $server?->setting('silo_events_enabled', false) === true,
            'tracearrOptionsUrl' => route('filament.admin.studio.servers.tracearr-options', $server === null ? [] : ['server' => $server->id]),
            'dashboardUrl' => $server === null ? null : route('filament.admin.studio.servers.dashboard', $server),
            'plexUrl' => route('filament.admin.studio.servers.plex'),
            'plexName' => AdminServerToolsController::signIn($request, $server)['name'] ?? null,
            'plexPending' => isset(AdminServerToolsController::signIn($request, $server)['pin']),
            'toolsUrl' => $server !== null ? route('filament.admin.studio.servers.tools', $server) : null,
            'testUrl' => route('filament.admin.studio.servers.test', $server === null ? [] : ['server' => $server->id]),
            'removeUrl' => $server !== null ? route('filament.admin.studio.servers.remove', $server) : null,
            'usersUrl' => $server !== null ? route('filament.admin.studio.servers.users', $server) : null,
            'requestSetupUrl' => $server !== null && AdminRole::can($admin, Permission::INTEGRATIONS) ? route('filament.admin.studio.requests.settings', ['server' => $server->id]) : null,
        ]);
    }

    public function saveServer(Request $request, ServerSync $sync, ?MediaServer $server = null): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => [$server === null ? 'required' : 'nullable', Rule::enum(ServerType::class)],
            'url' => ['required', 'url:http,https', 'max:255'],
            'public_url' => ['nullable', 'url:http,https', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'is_enabled' => ['required', 'boolean'],
            'monitoring_source' => ['sometimes', 'required', Rule::in(MonitoringSource::MODES)],
            'silo_session_control' => ['sometimes', 'boolean'],
            'silo_events_enabled' => ['sometimes', 'boolean'],
            'tracearr_server_id' => ['nullable', 'uuid', Rule::unique('media_servers', 'tracearr_server_id')->ignore($server?->id)],
        ]);
        try {
            $data['url'] = ServerHttp::checkedBase($data['url']);
        } catch (MediaServerException $error) {
            throw ValidationException::withMessages(['url' => $error->getMessage()]);
        }

        $mode = $data['monitoring_source'] ?? $server->monitoring_source ?? 'auto';
        $mapping = array_key_exists('tracearr_server_id', $data) ? $data['tracearr_server_id'] : $server?->tracearr_server_id;
        if ($mode === 'tracearr' && $mapping === null) {
            throw ValidationException::withMessages(['tracearr_server_id' => 'Choose the Tracearr server ID.']);
        }
        $monitoringChanged = $mode !== ($server->monitoring_source ?? 'auto') || $mapping !== $server?->tracearr_server_id;
        if ($mapping !== null && $monitoringChanged && ($mode !== 'native' || $mapping !== $server?->tracearr_server_id)) {
            $type = $server->type ?? ServerType::from($data['type']);
            $client = Tracearr::fromSettings();
            try {
                $options = $client === null ? [] : app(TracearrServerMapping::class)->options($client, $type, $server);
            } catch (MediaServerException) {
                throw ValidationException::withMessages(['tracearr_server_id' => __('Tracearr server discovery is unavailable.')]);
            }
            if (! collect($options)->contains(fn (array $option) => $option['id'] === $mapping && ! $option['assigned'])) {
                throw ValidationException::withMessages(['tracearr_server_id' => __('Choose an available Tracearr server of the same provider.')]);
            }
        }
        if ($monitoringChanged) {
            $data['monitoring_since'] = now();
        }

        $changed = $server === null || rtrim($server->url, '/') !== $data['url'];
        $key = $data['api_key'] ?? null;
        if (! filled($key) && ($server->type ?? ServerType::tryFrom($data['type'] ?? '')) === ServerType::Plex) {
            $key = AdminServerToolsController::signIn($request, $server)['token'] ?? null;
        }
        $data['api_key'] = $key;
        if ($changed && ! filled($key)) {
            throw ValidationException::withMessages(['api_key' => __('Enter the key for this address.')]);
        }
        if ($server !== null) {
            unset($data['type']);
        }
        if (! filled($key)) {
            unset($data['api_key']);
        }

        $controlChanged = false;
        foreach (['silo_session_control', 'silo_events_enabled'] as $setting) {
            if (! array_key_exists($setting, $data)) {
                continue;
            }
            if (($server->type ?? ServerType::tryFrom($data['type'] ?? '')) === ServerType::Silo) {
                $value = (bool) $data[$setting];
                if ($value !== ($server?->setting($setting, false) === true)) {
                    $controlChanged = true;
                    $settings = $data['settings'] ?? $server->settings ?? [];
                    $settings[$setting] = $value;
                    $data['settings'] = $settings;
                }
            }
            unset($data[$setting]);
        }
        $draft = $server !== null ? $server->replicate() : new MediaServer;
        $draft->fill($data);
        if ($changed || filled($key)) {
            try {
                $info = $sync->check($draft);
            } catch (MediaServerException $error) {
                throw ValidationException::withMessages(['url' => $error->getMessage()]);
            }

            $settings = $draft->settings ?? [];
            if ($info->version !== null) {
                $settings['version'] = $info->version;
            }
            $data['settings'] = $settings;
            if ($server === null) {
                $draft->fill($data);
            }
            $draft->forceFill(['last_checked_at' => now(), 'last_error' => null]);
        }

        if ($server === null) {
            $draft->save();
            Audit::log('server.created', $draft, ['name' => $draft->name, 'type' => $draft->type->value]);
            try {
                $count = $sync->syncLibraries($draft);
                Inertia::flash('notice', __('Server connected. :count libraries found.', compact('count')));
            } catch (MediaServerException) {
                Inertia::flash('notice', __('Server saved. Use the server tools to try loading libraries again.'));
            }
        } else {
            if ($changed || filled($key)) {
                $server->forceFill(['last_checked_at' => now(), 'last_error' => null]);
            }
            $server->fill($data)->save();
            Audit::log('server.updated', $server, ['name' => $server->name, 'key_changed' => filled($key)]);
            Inertia::flash('notice', __('Server saved.'));
        }

        if ($monitoringChanged || $controlChanged || $changed || filled($key)) {
            Cache::forget(ActivityCollector::LIVE);
            Cache::forget('clubarr:activity:backoff:'.($server ?? $draft)->id);
            Cache::forget(SiloEventHints::statusKey(($server ?? $draft)->id));
            Cache::forget(SiloEventHints::signalKey(($server ?? $draft)->id));
            Cache::forget(SiloEventHints::retryKey(($server ?? $draft)->id));
        }
        AdminServerToolsController::clearSignIn($request);

        return to_route('filament.admin.studio.servers');
    }
}
