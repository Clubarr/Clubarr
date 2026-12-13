<?php

namespace App\Http\Controllers;

use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Audit;
use App\Services\Backups;
use App\Services\SingleSignOn;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Languages;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class AdminSettingsController
{
    private const TABS = [
        'general' => 'General', 'security' => 'Security', 'invites' => 'Invitations', 'members' => 'Members',
        'automation' => 'Automation', 'backup' => 'Backup', 'waitlist' => 'Waiting list', 'portal' => 'Member portal',
    ];

    public function show(Request $request, SiteSettings $settings): Response
    {
        $admin = $this->admin($request);
        $tab = $request->string('tab')->toString();
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'general';
        $groups = $this->groups($tab);
        foreach ($groups as &$group) {
            foreach ($group['fields'] as &$field) {
                $value = $settings->get($field['id']);
                $field['value'] = match ($field['type']) {
                    'checkbox' => $value === '1',
                    'password' => '',
                    'multiselect' => array_values(array_filter(explode(',', (string) $value))),
                    default => $value ?? '',
                };
                $field['stored'] = $field['type'] === 'password' && filled($value);
                unset($field['rules']);
            }
            unset($field);
        }
        unset($group);
        $templates = $tab === 'invites' ? $this->templates() : [];
        $packages = $tab === 'invites' ? json_decode((string) $settings->get('apply_packages'), true) : [];
        $backup = $tab === 'backup' && Backups::supported() ? [
            'files' => array_map(fn (array $file) => [
                'name' => $file['name'], 'size' => Number::fileSize($file['size']), 'date' => date('Y-m-d H:i', $file['time']),
            ], Backups::list()),
            'keep' => Backups::KEEP, 'createUrl' => route('filament.admin.studio.backup.create'),
            'downloadUrl' => route('filament.admin.studio.backup.download'), 'restoreUrl' => route('filament.admin.studio.backup.restore'),
        ] : null;

        return Inertia::render('AdminSettings', StudioLayout::for($admin, 'settings') + [
            'tab' => $tab, 'title' => __(self::TABS[$tab]), 'groups' => $groups, 'backup' => $backup,
            'tabs' => collect(self::TABS)->map(fn (string $label, string $key) => [
                'id' => $key, 'label' => __($label), 'url' => route('filament.admin.studio.settings', ['tab' => $key]),
            ])->values(),
            'saveUrl' => $tab === 'backup' ? null : route('filament.admin.studio.settings.save', $tab),
            'packages' => array_values(array_filter(is_array($packages) ? $packages : [], 'is_array')),
            'templates' => (object) $templates,
            'appearanceUrl' => route('filament.admin.studio.look'),
            'automationUrl' => route('filament.admin.studio.automation'),
            'frontPageUrl' => route('filament.admin.studio.front-page'),
        ]);
    }

    public function save(Request $request, SiteSettings $settings, string $tab): RedirectResponse
    {
        $this->admin($request);
        abort_if(! isset(self::TABS[$tab]) || $tab === 'backup', 404);
        $rules = [];
        foreach ($this->groups($tab) as $group) {
            foreach ($group['fields'] as $field) {
                $rules[$field['id']] = $field['rules'];
            }
        }
        if ($tab === 'members') {
            $rules['switch_servers.*'] = ['required', 'integer', 'distinct', Rule::in(array_keys($this->moveServers()))];
        }
        if ($tab === 'invites') {
            $rules += [
                'apply_packages' => ['present', 'array', 'max:10'],
                'apply_packages.*' => ['required', 'array:label,template_id,description'],
                'apply_packages.*.label' => ['required', 'string', 'max:80'],
                'apply_packages.*.template_id' => ['required', 'integer', Rule::exists('invitations', 'id')->where('is_template', true)],
                'apply_packages.*.description' => ['nullable', 'string', 'max:300'],
            ];
        }
        /** @var array<string, mixed> $data */
        $data = $request->validate($rules);
        $previous2fa = $settings->get('admin_2fa_required');
        $values = collect($data)->reject(fn ($value, string $key) => in_array($key, SiteSettings::SECRET, true) && blank($value))
            ->map(fn ($value, string $key) => match ($key) {
                'switch_servers' => implode(',', (array) $value),
                'apply_packages' => json_encode(array_values($value), JSON_THROW_ON_ERROR),
                default => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
            })->all();
        $settings->set($values);
        Audit::log('settings.saved', null, ['keys' => array_keys($values)]);
        if (isset($values['admin_2fa_required']) && $previous2fa !== $values['admin_2fa_required']) {
            Audit::log($values['admin_2fa_required'] === '1' ? 'security.admin_2fa_required' : 'security.admin_2fa_optional');
        }
        Inertia::flash('notice', __('Settings saved.'));

        return to_route('filament.admin.studio.settings', ['tab' => $tab]);
    }

    public function backupNow(Request $request, Backups $backups): RedirectResponse
    {
        $this->admin($request, Permission::BACKUPS_MANAGE);
        abort_unless(Backups::supported(), 404);
        $backups->automatic();
        Audit::log('backup.made');
        Inertia::flash('notice', __('Backup made.'));

        return back(fallback: route('filament.admin.studio.backups'));
    }

    public function downloadBackup(Request $request, Backups $backups): HttpResponse
    {
        $this->admin($request, Permission::BACKUPS_MANAGE);
        abort_unless(Backups::supported(), 404);
        $data = $request->validate(['password' => ['required', 'string', 'min:10', 'max:200', 'confirmed']]);
        $file = $backups->export($data['password']);
        Audit::log('backup.downloaded');

        return response()->streamDownload(fn () => print $file, 'clubarr-backup-'.now()->format('Y-m-d').'.clubarr', ['Content-Type' => 'application/octet-stream']);
    }

    public function restoreBackup(Request $request, Backups $backups): HttpResponse
    {
        $admin = $this->admin($request, Permission::BACKUPS_MANAGE);
        abort_unless(Backups::supported(), 404);
        $data = $request->validate([
            'source' => ['required', Rule::in(['automatic', 'file'])],
            'backup' => ['required_if:source,automatic', 'nullable', 'string', 'max:120'],
            'file' => ['required_if:source,file', 'nullable', 'file', 'max:512000'],
            'password' => ['required_if:source,file', 'nullable', 'string', 'max:200'],
            'understood' => ['accepted'],
        ]);
        try {
            if ($data['source'] === 'file') {
                $backups->restoreFile((string) $request->file('file')?->get(), $data['password']);
            } else {
                $backups->restoreAutomatic($data['backup']);
            }
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['restore' => $error->getMessage()]);
        }

        Auth::logout();
        Audit::log('backup.restored', null, ['by' => $admin->email, 'from' => $data['source'] === 'file' ? 'file' : $data['backup']]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Inertia::location(route('filament.admin.auth.login'));
    }

    private function groups(string $tab): array
    {
        $toggle = fn (string $id, string $label, string $help = '') => $this->field($id, $label, 'checkbox', ['boolean'], $help);
        $text = fn (string $id, string $label, int $max, string $type = 'text', string $help = '') => $this->field($id, $label, $type, ['nullable', 'string', 'max:'.$max], $help, max: $max);
        $number = fn (string $id, string $label, int $max, string $help = '') => $this->field($id, $label, 'number', ['nullable', 'integer', 'min:0', 'max:'.$max], $help, max: $max);
        $select = fn (string $id, string $label, array $choices, array $rules, string $help = '') => $this->field($id, $label, 'select', $rules, $help, $choices);
        $template = fn (string $id, string $label) => $select($id, $label, $this->templates(), ['nullable', 'integer', Rule::exists('invitations', 'id')->where('is_template', true)]);
        $group = fn (string $title, array $fields, string $help = '') => ['title' => __($title), 'fields' => $fields, 'help' => __($help)];
        $retention = 'Set to 0 to keep this data indefinitely.';

        return match ($tab) {
            'general' => [$group('Your Clubarr', [
                $this->field('site_name', 'Name', 'text', ['required', 'string', 'max:60'], max: 60),
                $select('locale', 'Language', Languages::options(), ['required', Rule::in(array_keys(Languages::options()))]),
                $text('help_text', 'Getting started text', 5000, 'textarea', 'Plain text shown to members on their page.'),
                $toggle('update_check', 'Tell me when a new Clubarr version is out', 'Checks the public GitHub release list daily.'),
            ])],
            'security' => [
                $group('Single sign-on (OpenID Connect)', [
                    $toggle('oidc_enabled', 'Enable single sign-on'),
                    $this->field('oidc_issuer', 'Issuer URL', 'url', ['nullable', 'url:https', 'max:255'], max: 255),
                    $text('oidc_label', 'Button text', 40),
                    $text('oidc_client_id', 'Client ID', 200),
                    $text('oidc_client_secret', 'Client secret', 500, 'password'),
                    $toggle('oidc_members', 'Allow members to sign in with SSO', 'Require two-factor authentication at your provider. SSO uses that provider’s login checks.'),
                ], __('Configure this redirect URI at your provider: :url. SSO signs in existing accounts by verified email.', ['url' => SingleSignOn::redirectUri()])),
                $group('Account protection', [
                    $toggle('admin_2fa_required', 'Require two-factor sign-in for admins'),
                    $toggle('login_alerts', 'Email users about sign-ins from new devices', 'Requires mail to be enabled.'),
                ]),
            ],
            'invites' => [
                $group('Invitation page', [
                    $toggle('invite_celebration', 'Celebrate valid invitations'),
                    $select('invite_celebration_intensity', 'Celebration intensity', ['subtle' => __('Subtle'), 'celebration' => __('Celebration'), 'extreme' => __('Extreme')], ['sometimes', 'required', Rule::in(['subtle', 'celebration', 'extreme'])]),
                    $text('invite_celebration_text', 'Celebration message', 500, 'textarea'),
                    $text('invite_welcome', 'Welcome text', 3000, 'textarea', 'Shown on the first step of every invitation.'),
                    $toggle('link_existing', 'Allow members to link an existing Jellyfin or Emby account'),
                    $number('invite_reminder_days', 'Remind after (days)', 60, 'Send one reminder for unused invitations sent by email. Set to 0 to disable.'),
                ]),
                $group('Applications', [
                    $toggle('apply_enabled', 'Accept applications at /apply'),
                    $template('apply_template_id', 'Default invitation template'),
                    $text('apply_questions', 'Questions', 1000, 'textarea', 'One per line, up to 5. Answers appear under Applications.'),
                ]),
                $group('Member invitations', [
                    $number('member_invites_per_month', 'Invitations per member per month', 50, 'Set to 0 to disable.'),
                    $template('member_invite_template_id', 'Template for member invitations'),
                    $toggle('member_invites_approval', 'Approve each invitation before the link works'),
                ]),
            ],
            'members' => [
                $group('Member access', [
                    $number('extra_users_max', 'Extra household users', 10, 'Jellyfin and Emby users share the member’s access and stream limits.'),
                    $number('self_pause_days', 'Maximum access pause (days)', 365, 'The paused time is added back when the member returns.'),
                    $this->field('switch_servers', 'Servers members may switch to', 'multiselect', ['present', 'array'], 'Switching creates the account on the new server and removes it from the previous one.', $this->moveServers()),
                ]),
                $group('Member features', [
                    $toggle('episode_alerts', 'Tell members about new episodes'),
                    $toggle('club_posts', 'Allow posts and comments in the club'),
                    $toggle('wishes_enabled', 'Allow members to wish for titles and vote'),
                    $toggle('push_enabled', 'Allow push notifications on member devices'),
                    $toggle('status_page', 'Show a public service status page at /status'),
                ]),
            ],
            'portal' => [$group('Member portal display', [
                $toggle('portal_home_discovery', 'Show new and upcoming titles on member home'),
                $toggle('portal_statistics', 'Show statistics in member navigation and home'),
                $toggle('portal_library_link', 'Show library search in member navigation and home'),
                $toggle('portal_community_wishes', 'Show Wishes tab in Community'),
                $toggle('portal_community_events', 'Show Events tab in Community'),
                $toggle('portal_community_news', 'Show News tab in Community'),
            ], 'These options change visibility only. They do not grant or revoke access to features.')],
            'automation' => [$group('Access and data retention', [
                $number('inactive_days', 'Pause inactive members after (days)', 3650, 'Streaming, recent media account activity and visits to Clubarr keep access active. Members get up to seven days’ notice. Plex needs a matching online server in Tracearr. Set to 0 to turn off automatic pauses.'),
                $number('cleanup_days', 'Remove server access after expiry (days)', 3650, 'The Clubarr account remains. Set to 0 to disable.'),
                $number('retention_log_days', 'Audit log retention (days)', 3650, $retention),
                $number('retention_invitations_days', 'Expired and used invitations retention (days)', 3650, $retention),
                $number('retention_requests_days', 'Closed requests and waiting list retention (days)', 3650, $retention),
            ])],
            'waitlist' => [$group('Waiting list', [
                $toggle('waitlist_auto_invite', 'Automatically invite the next person when a place opens', 'Clubarr checks every 10 minutes, including after a member is paused. The next person receives a 48-hour invitation when all servers in the selected invitation have room.'),
                $select('waitlist_template_id', 'Invitation to copy', Invitation::where('from_waitlist', false)->with('mediaServers')->latest()->limit(200)->get()
                    ->mapWithKeys(fn (Invitation $invite) => [$invite->id => ($invite->label ?: $invite->code_hint.'…').' · '.$invite->mediaServers->pluck('name')->implode(', ')])->all(),
                    ['nullable', 'integer', Rule::exists('invitations', 'id')->where('from_waitlist', false)], 'Sets the servers, libraries and limits for the waiting list. Leave empty to turn off /waitlist.'),
            ])],
            default => [],
        };
    }

    private function field(string $id, string $label, string $type, array $rules, string $help = '', array $options = [], ?int $max = null): array
    {
        return ['id' => $id, 'label' => __($label), 'type' => $type, 'rules' => $rules, 'help' => __($help),
            'options' => (object) $options, 'max' => $max, 'secret' => $type === 'password'];
    }

    private function templates(): array
    {
        return Invitation::where('is_template', true)->orderBy('label')->pluck('label', 'id')->map(fn ($label) => $label ?: __('Template'))->all();
    }

    private function moveServers(): array
    {
        return MediaServer::where('type', '!=', ServerType::Plex->value)->orderBy('name')->pluck('name', 'id')->all();
    }

    private function admin(Request $request, string $permission = Permission::SETTINGS): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && AdminRole::can($user, $permission), 403);

        return $user;
    }
}
