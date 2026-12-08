<?php

namespace App\Http\Controllers;

use App\Integrations\Discord;
use App\Integrations\IntegrationEngine;
use App\Models\ApiKey;
use App\Models\User;
use App\Plugins\Sdk\Extensions;
use App\Services\AdminAlerts;
use App\Services\AlertChannels;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

final class AdminSystemController
{
    private const ALERT_FIELDS = [
        'discord' => ['alerts_webhook_url' => ['Webhook URL', 300, 'regex:'.AdminAlerts::WEBHOOK_PATTERN]],
        'ntfy' => ['alerts_ntfy_url' => ['Topic address', 300, 'regex:~^https?://[^\s?#@]+/[\w-]{1,64}/?$~'],
            'alerts_ntfy_token' => ['Access token (optional)', 500, 'string']],
        'telegram' => ['alerts_telegram_token' => ['Bot token', 500, 'regex:'.AlertChannels::TELEGRAM_TOKEN],
            'alerts_telegram_chat' => ['Chat ID', 70, 'regex:'.AlertChannels::TELEGRAM_CHAT]],
        'gotify' => ['alerts_gotify_url' => ['Address', 255, 'url:http,https'],
            'alerts_gotify_token' => ['Application token', 500, 'string']],
        'webhook' => ['alerts_hook_url' => ['Address', 300, 'regex:~^https?://[^\s?#@]+$~'],
            'alerts_hook_secret' => ['Signing secret (optional)', 500, 'string']],
    ];

    private const DISCORD_FIELDS = [
        'discord_client_id' => ['Application (client) ID', 32, 'regex:/^\d+$/'],
        'discord_client_secret' => ['Client secret', 200, 'string'],
        'discord_bot_token' => ['Bot token', 200, 'string'],
        'discord_guild_id' => ['Server ID', 32, 'regex:/^\d+$/'],
        'discord_role_id' => ['Member role ID', 32, 'regex:/^\d+$/'],
        'discord_public_key' => ['Public key for slash commands (optional)', 64, 'regex:/^[0-9a-fA-F]{64}$/'],
    ];

    public function alerts(Request $request, SiteSettings $settings): Response
    {
        $admin = $this->admin($request);
        $events = AdminAlerts::labels();
        $selected = $settings->get('alerts_events');
        $configured = AlertChannels::configured();
        $help = [
            'discord' => __('Copy a webhook URL from the Discord channel settings under Integrations → Webhooks.'),
            'ntfy' => __('Enter a topic address such as https://ntfy.sh/a-long-random-name. Anyone who knows a public topic can read it.'),
            'telegram' => __('Create a bot with @BotFather, add it to your chat or channel, and enter the chat ID or @channel name.'),
            'gotify' => __('Enter your Gotify server address and create an application token under Apps.'),
            'webhook' => __('Clubarr posts JSON with site, text and time. A signing secret adds an HMAC-SHA256 signature in X-Clubarr-Signature.'),
        ];

        return Inertia::render('AdminAlertSettings', StudioLayout::for($admin, 'alerts') + [
            'events' => $events,
            'eventChannels' => AdminAlerts::eventChannels(),
            'repeatMinutes' => (int) $settings->get('alerts_repeat_minutes'),
            'selected' => $selected === null ? array_keys($events) : array_values(array_intersect(explode(',', $selected), array_keys($events))),
            'channels' => collect(AlertChannels::labels())->map(fn (string $name, string $channel) => [
                'id' => $channel, 'name' => $name, 'help' => $help[$channel], 'configured' => in_array($channel, $configured, true),
                'fields' => $this->fields(self::ALERT_FIELDS[$channel], $settings),
                'removeUrl' => route('filament.admin.studio.alerts.remove', $channel),
            ])->values(),
            'saveUrl' => route('filament.admin.studio.alerts.save'),
        ]);
    }

    public function saveAlerts(Request $request, SiteSettings $settings): RedirectResponse
    {
        $this->admin($request);
        $fields = array_merge(...array_values(self::ALERT_FIELDS));
        $data = $request->validate($this->rules($fields) + [
            'events' => ['present', 'array', 'max:'.count(AdminAlerts::EVENTS)],
            'events.*' => ['required', 'string', 'distinct', Rule::in(array_keys(AdminAlerts::EVENTS))],
            'test' => ['required', 'boolean'],
            'eventChannels' => ['sometimes', 'array:'.implode(',', array_keys(AdminAlerts::EVENTS))],
            'eventChannels.*' => ['array', 'max:'.count(AlertChannels::NAMES)],
            'eventChannels.*.*' => ['string', Rule::in(AlertChannels::NAMES)],
            'repeatMinutes' => ['sometimes', 'integer', 'min:0', 'max:60'],
        ]);
        $routing = isset($data['eventChannels']) ? ['alerts_event_channels' => json_encode($data['eventChannels'], JSON_THROW_ON_ERROR)] : [];
        if (isset($data['repeatMinutes'])) {
            $routing['alerts_repeat_minutes'] = (string) $data['repeatMinutes'];
        }
        $this->store($settings, array_intersect_key($data, $fields) + ['alerts_events' => implode(',', $data['events']) ?: '-'] + $routing);
        $channels = AlertChannels::configured();
        Audit::log('settings.alerts_saved', null, ['channels' => $channels]);
        $results = [];
        if ($data['test']) {
            $message = __(':site: test from Clubarr. Notifications work.', ['site' => $settings->get('site_name')]);
            foreach ($channels as $channel) {
                try {
                    AlertChannels::send($channel, $message);
                    $results[] = ['text' => __('Sent to :channel.', ['channel' => AlertChannels::labels()[$channel]]), 'ok' => true];
                } catch (RuntimeException $error) {
                    $results[] = ['text' => $error->getMessage(), 'ok' => false];
                }
            }
            if ($channels === []) {
                $results[] = ['text' => __('Set up a channel first.'), 'ok' => false];
            }
        }
        Inertia::flash(['notice' => __('Notification settings saved.'), 'alertResults' => $results]);

        return to_route('filament.admin.studio.alerts');
    }

    public function removeAlert(Request $request, SiteSettings $settings, string $channel): RedirectResponse
    {
        $this->admin($request);
        $settings->set(array_fill_keys(array_keys(self::ALERT_FIELDS[$channel]), ''));
        Audit::log('settings.alert_channel_removed', null, ['channel' => $channel]);
        Inertia::flash('notice', __('Notification channel removed.'));

        return to_route('filament.admin.studio.alerts');
    }

    public function discord(Request $request, SiteSettings $settings): Response
    {
        return Inertia::render('AdminDiscordSettings', StudioLayout::for($this->admin($request, Permission::INTEGRATIONS), 'integrations') + [
            'fields' => $this->fields(self::DISCORD_FIELDS, $settings),
            'redirectUrl' => Discord::redirectUrl(),
            'commandsUrl' => url('/api/discord/interactions'),
            'saveUrl' => route('filament.admin.studio.discord.save'),
        ]);
    }

    public function saveDiscord(Request $request, SiteSettings $settings): RedirectResponse
    {
        $this->admin($request, Permission::INTEGRATIONS);
        $data = $request->validate($this->rules(self::DISCORD_FIELDS) + ['action' => ['required', Rule::in(['save', 'test', 'register'])]]);
        $this->store($settings, array_intersect_key($data, self::DISCORD_FIELDS));
        $notice = __('Discord settings saved.');
        if ($data['action'] !== 'save') {
            $discord = Discord::fromSettings();
            if ($discord === null) {
                throw ValidationException::withMessages(['action' => __('Set up Discord first.')]);
            }
            try {
                if ($data['action'] === 'register') {
                    $discord->registerCommands();
                    $notice = __('The commands are on your Discord server.');
                } else {
                    $notice = __('Connected to Discord bot :name.', ['name' => IntegrationEngine::testDiscord($discord)->name]);
                }
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['action' => __('Discord rejected the request. Check the credentials and bot permissions.')]);
            }
        }
        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.discord');
    }

    public function apiKeys(Request $request): Response
    {
        $admin = $this->admin($request, Permission::SETTINGS);

        return Inertia::render('AdminApiKeys', StudioLayout::for($admin, 'api-keys') + [
            'keys' => ApiKey::with('creator:id,name,is_admin,admin_role,disabled_at')->latest('id')->get()->map(fn (ApiKey $key) => [
                'id' => $key->id, 'name' => $key->name, 'hint' => $key->hint, 'canInvite' => $key->can_invite,
                'scopes' => $key->scopes, 'rateLimit' => $key->rate_limit,
                // false when the admin who made it is no longer an active full admin: the key is refused.
                'active' => $key->usable(),
                'creator' => $key->creator?->name, 'lastUsed' => $key->last_used_at?->diffForHumans(),
                'created' => $key->created_at?->toDateString(), 'revokeUrl' => route('filament.admin.studio.api-keys.remove', $key),
            ]),
            'createUrl' => route('filament.admin.studio.api-keys.create'),
            'scopes' => self::scopeOptions(),
            'openapiUrl' => url('/api/v1/openapi.json'),
            'webhooksUrl' => route('filament.admin.studio.webhooks'),
        ]);
    }

    /** @return array<string, string> core scopes and the ones enabled plugins' endpoints need */
    private static function scopeOptions(): array
    {
        $scopes = array_map(fn ($label) => __($label), ApiKey::SCOPES);
        foreach (app(Extensions::class)->apiRoutes() as $route) {
            $scopes[$route['scope']] ??= $route['scope'].' ('.$route['plugin'].')';
        }

        return $scopes;
    }

    public function issueKey(Request $request): RedirectResponse
    {
        $admin = $this->admin($request, Permission::SETTINGS);
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'can_invite' => ['required', 'boolean'],
            // Without scopes a key works as before (read, and invite when allowed); with them it can do only those.
            'scopes' => ['nullable', 'array', 'max:50'], 'scopes.*' => ['string', Rule::in(array_keys(self::scopeOptions()))],
            'rate_limit' => ['nullable', 'integer', 'min:1', 'max:6000']]);
        [$key, $token] = ApiKey::issue($data['name'], (bool) $data['can_invite'], $admin);
        $key->forceFill(['scopes' => empty($data['scopes']) ? null : array_values(array_unique($data['scopes'])), 'rate_limit' => $data['rate_limit'] ?? null])->save();
        Audit::log('api.key_created', $key, ['name' => $key->name, 'can_invite' => $key->can_invite, 'scopes' => $key->scopes, 'rate_limit' => $key->rate_limit]);
        Inertia::flash('newApiKey', $token);

        return to_route('filament.admin.studio.api-keys');
    }

    public function revokeKey(Request $request, ApiKey $key): RedirectResponse
    {
        $this->admin($request, Permission::SETTINGS);
        $key->delete();
        Audit::log('api.key_revoked', null, ['name' => $key->name]);
        Inertia::flash('notice', __('API key revoked.'));

        return to_route('filament.admin.studio.api-keys');
    }

    /** @param array<string, array{string, int, string}> $fields */
    private function fields(array $fields, SiteSettings $settings): array
    {
        return collect($fields)->map(function (array $field, string $key) use ($settings) {
            $secret = in_array($key, SiteSettings::SECRET, true);

            return ['id' => $key, 'label' => __($field[0]), 'max' => $field[1], 'secret' => $secret,
                'value' => $secret ? '' : (string) $settings->get($key), 'stored' => $secret && filled($settings->get($key))];
        })->values()->all();
    }

    /** @param array<string, array{string, int, string}> $fields */
    private function rules(array $fields): array
    {
        return array_map(fn (array $field) => ['nullable', 'string', 'max:'.$field[1], $field[2]], $fields);
    }

    private function store(SiteSettings $settings, array $data): void
    {
        $values = collect($data)->reject(fn ($value, string $key) => in_array($key, SiteSettings::SECRET, true) && blank($value))
            ->map(fn ($value) => trim((string) $value))->all();
        $settings->set($values);
        Audit::log('settings.saved', null, ['keys' => array_keys($values)]);
    }

    private function admin(Request $request, string $permission = Permission::SETTINGS): User
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && AdminRole::can($admin, $permission), 403);

        return $admin;
    }
}
