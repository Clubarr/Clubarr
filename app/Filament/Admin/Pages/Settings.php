<?php

namespace App\Filament\Admin\Pages;

use App\Enums\ServerType;
use App\Filament\Admin\Concerns\FullAdminsOnly;
use App\Filament\Admin\NavigationGroup;
use App\Http\Middleware\ApplySiteLocale;
use App\Models\ClubPost;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Services\Audit;
use App\Services\Backups;
use App\Services\LoginGuard;
use App\Services\SingleSignOn;
use App\Services\SiteSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * @property-read Schema $form
 */
class Settings extends Page
{
    use FullAdminsOnly;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 10;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::System;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Unexposed]
    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    #[Unexposed]
    public function getTitle(): string
    {
        return __('Settings');
    }

    #[Unexposed]
    public function mount(): void
    {
        $values = app(SiteSettings::class)->all() + SiteSettings::DEFAULTS;
        $values['admin_2fa_required'] = ($values['admin_2fa_required'] ?? '1') !== '0';
        $values['update_check'] = ($values['update_check'] ?? '1') !== '0';
        $values['apply_enabled'] = ($values['apply_enabled'] ?? '0') === '1';
        $values['oidc_enabled'] = ($values['oidc_enabled'] ?? '0') === '1';
        $values['member_invites_approval'] = ($values['member_invites_approval'] ?? '0') === '1';
        $values['link_existing'] = ($values['link_existing'] ?? '1') !== '0';
        $values['episode_alerts'] = ($values['episode_alerts'] ?? '1') !== '0';
        $values['status_page'] = ($values['status_page'] ?? '0') === '1';
        $values['wishes_enabled'] = ($values['wishes_enabled'] ?? '1') !== '0';
        $values['club_posts'] = ($values['club_posts'] ?? '1') !== '0';
        $values['push_enabled'] = ($values['push_enabled'] ?? '1') !== '0';
        $values['switch_servers'] = array_values(array_filter(explode(',', (string) ($values['switch_servers'] ?? ''))));
        $values['apply_packages'] = array_values(array_filter((array) json_decode((string) ($values['apply_packages'] ?? ''), true), 'is_array'));
        $values['oidc_members'] = ($values['oidc_members'] ?? '0') === '1';
        $values['login_alerts'] = ($values['login_alerts'] ?? '1') !== '0';
        foreach (SiteSettings::SECRET as $secret) {
            unset($values[$secret]); // never sent to the browser
        }
        $this->form->fill($values);
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Tabs::make('settings')->persistTabInQueryString()->tabs([
                Tab::make(__('General'))->key('general')->icon(Heroicon::OutlinedHome)->columns(2)->schema([
                    TextInput::make('site_name')->label(__('Name'))->required()->maxLength(60),
                    Select::make('locale')->label(__('Language'))->options(ApplySiteLocale::LOCALES)->required(),
                    Text::make(__('Theme, colours, logo, font and backgrounds: Site → Look. The front page: Site → Front page.'))->columnSpanFull(),
                    Textarea::make('help_text')->label(__('Getting started text'))->rows(6)->maxLength(5000)->columnSpanFull()
                        ->helperText(__('Shown to members on their page: which apps to use, house rules, where to ask. Plain text.')),
                    Toggle::make('update_check')->label(__('Tell me when a new Clubarr is out'))->columnSpanFull()
                        ->helperText(__('Once a day Clubarr reads the public list of releases on GitHub. Nothing about your Clubarr is sent.')),
                ]),
                Tab::make(__('Security'))->key('security')->icon(Heroicon::OutlinedShieldCheck)->schema([
                    Section::make(__('Single sign-on (OpenID Connect)'))->columns(2)
                        ->description(__('Sign in with Authentik, Authelia, Keycloak or similar. Only existing accounts can sign in (by a verified email); SSO never makes accounts. Redirect URI for the provider: :url', ['url' => SingleSignOn::redirectUri()]))
                        ->schema([
                            Toggle::make('oidc_enabled')->label(__('On'))->columnSpanFull(),
                            TextInput::make('oidc_issuer')->label(__('Issuer URL'))->url()->maxLength(255)->placeholder('https://auth.example.com/application/o/clubarr')
                                ->regex('~^https://~')->helperText(__('Must be https. Clubarr reads /.well-known/openid-configuration from it.')),
                            TextInput::make('oidc_label')->label(__('Button text'))->maxLength(40)->placeholder(__('Sign in with SSO')),
                            TextInput::make('oidc_client_id')->label(__('Client ID'))->maxLength(200),
                            TextInput::make('oidc_client_secret')->label(__('Client secret'))->password()->revealable()->maxLength(500)->autocomplete('off')
                                ->helperText(__('Stored encrypted; leave empty to keep it.')),
                            Toggle::make('oidc_members')->label(__('Members may use it too'))->columnSpanFull()
                                ->helperText(__('Off: only admins. Signing in this way skips Clubarr\'s own two-factor step, so require two-factor at the provider.')),
                        ]),
                    Toggle::make('admin_2fa_required')->label(__('Require two-factor sign-in for admins'))
                        ->helperText(__('Recommended. Admins can change members\' access and see server keys; with this on, a stolen password is not enough. Admins without it set up are asked to on their next sign-in.')),
                    Toggle::make('login_alerts')->label(__('Mail people when their account is signed in to from a new device'))
                        ->helperText(__('Needs mail. After :count failed sign-ins an account is locked for :minutes minutes either way, and failed sign-ins are in the log.', ['count' => LoginGuard::MAX_FAILURES, 'minutes' => LoginGuard::LOCK_MINUTES])),
                ]),
                Tab::make(__('Invitations'))->key('invites')->icon(Heroicon::OutlinedTicket)->schema([
                    Section::make(__('The invitation page'))->schema([
                        Textarea::make('invite_welcome')->label(__('Welcome text'))->rows(4)->maxLength(3000)
                            ->placeholder(__('e.g. "Welcome to our little cinema! Films and series for family and friends."'))
                            ->helperText(__('Shown on the first step of every invitation, above what they get. Plain text.')),
                    ]),
                    Section::make(__('Users they already have'))->schema([
                        Toggle::make('link_existing')->label(__('Members may link a Jellyfin or Emby user they already have'))
                            ->helperText(__('On their page and on an invitation: they sign in with that user\'s name and password, which only the server checks. Administrators of the server can never be linked. You can always link users yourself on a member.')),
                    ]),
                    Section::make(__('Reminders'))->schema([
                        TextInput::make('invite_reminder_days')->label(__('Remind after'))->numeric()->minValue(0)->maxValue(60)->suffix(__('days'))
                            ->helperText(__('An invitation mailed to someone and not used gets one reminder mail. 0: no reminders.')),
                    ]),
                    Section::make(__('Apply to join'))->columns(2)
                        ->description(__('A public page (/apply) where people ask to join. You approve under Applications, and they get an invitation by mail.'))->schema([
                            Toggle::make('apply_enabled')->label(__('Open'))->columnSpanFull(),
                            Select::make('apply_template_id')->label(__('Template for approved applications'))->placeholder(__('Choose when approving'))
                                ->options(fn () => Invitation::where('is_template', true)->orderBy('label')->pluck('label', 'id')->map(fn ($l) => $l ?: __('Template'))->all()),
                            Repeater::make('apply_packages')->label(__('What they can choose'))->columnSpanFull()->reorderable()->collapsible()
                                ->addActionLabel(__('Add a choice'))->maxItems(10)->defaultItems(0)
                                ->schema([
                                    TextInput::make('label')->label(__('Name'))->required()->maxLength(80)->placeholder(__('e.g. Films (Jellyfin)')),
                                    Select::make('template_id')->label(__('Template'))->required()
                                        ->options(fn () => Invitation::where('is_template', true)->orderBy('label')->pluck('label', 'id')->map(fn ($l) => $l ?: __('Template'))->all()),
                                    TextInput::make('description')->label(__('A few words'))->maxLength(300)->columnSpanFull(),
                                ])->columns(2)
                                ->helperText(__('Each choice gives the servers, libraries and limits of its template; they may leave out servers they don\'t need. None: they just apply, and you choose when approving.')),
                            Textarea::make('apply_questions')->label(__('Your questions'))->rows(3)->maxLength(1000)->columnSpanFull()
                                ->placeholder(__("Who do you know here?\nWhat do you watch on?"))
                                ->helperText(__('One per line, at most 5. People must answer them; you see the answers under Applications.')),
                        ]),
                    Section::make(__('Members invite friends'))->columns(2)
                        ->description(__('Members get "Invite a friend": one person per invitation, valid 7 days, with the servers, libraries and limits of the template. You see who invited whom.'))->schema([
                            TextInput::make('member_invites_per_month')->label(__('Invitations per member a month'))->numeric()->minValue(0)->maxValue(50)
                                ->helperText(__('0: off.')),
                            Select::make('member_invite_template_id')->label(__('Template'))->placeholder(__('None (off)'))
                                ->options(fn () => Invitation::where('is_template', true)->orderBy('label')->pluck('label', 'id')->map(fn ($l) => $l ?: __('Template'))->all())
                                ->helperText(__('Make one under Invitations: "Save as a template instead".')),
                            Toggle::make('member_invites_approval')->label(__('I approve each invitation first'))->columnSpanFull()
                                ->helperText(__('The link works, and is mailed, only after you approve it under Invitations (filter "Waits for approval").')),
                        ]),
                ]),
                Tab::make(__('Members'))->key('members')->icon(Heroicon::OutlinedUsers)->schema([
                    Section::make(__('What members may do themselves'))->description(__('On My page → Your access. 0 or empty: off.'))->columns(2)->schema([
                        TextInput::make('extra_users_max')->label(__('Extra users for their family'))->numeric()->minValue(0)->maxValue(10)
                            ->helperText(__('Jellyfin and Emby. They get the member\'s libraries, follow the member\'s access, and their streams count as the member\'s.')),
                        TextInput::make('self_pause_days')->label(__('Pause their access for at most'))->numeric()->minValue(0)->maxValue(365)->suffix(__('days'))
                            ->helperText(__('Their users are paused; the time paused is added to their end date when they come back.')),
                        Toggle::make('episode_alerts')->label(__('Tell members about new episodes of their shows'))->columnSpanFull()
                            ->helperText(__('Daily, by mail and Discord: shows they watched lately that got something new. Each member can turn it off.')),
                        Toggle::make('club_posts')->label(__('Members may write posts and comments in the club'))->columnSpanFull()
                            ->helperText(__('Under Club, with their name. Members can report a post; after :count reports it is hidden until you look at it under Members → Club posts. Off: the club only shows what happens.', ['count' => ClubPost::HIDE_AFTER_REPORTS])),
                        Toggle::make('wishes_enabled')->label(__('Members may wish for titles and vote'))->columnSpanFull()
                            ->helperText(__('A Wishes page for members; you see the wishes under Members → Wishes, and the voters hear when you add one.')),
                        Toggle::make('push_enabled')->label(__('Members may get notifications on their phone'))->columnSpanFull()
                            ->helperText(__('They turn it on per device on My page (needs https). The notification only wakes the phone; the words come from Clubarr, so the push services never see them.')),
                        Toggle::make('status_page')->label(__('A public status page at /status'))->columnSpanFull()
                            ->helperText(__('Whether the servers answer, how often they did the last 30 days, and planned maintenance. No names of members.')),
                        Select::make('switch_servers')->label(__('Servers they may move to'))->multiple()->columnSpanFull()
                            ->options(fn () => MediaServer::orderBy('name')->get()->filter(fn (MediaServer $s) => $s->type !== ServerType::Plex)->pluck('name', 'id')->all())
                            ->helperText(__('They get a user there (all libraries) and the old one is removed. Not Plex. Full servers are not offered.')),
                    ]),
                ]),
                Tab::make(__('Automation'))->key('automation')->icon(Heroicon::OutlinedCog)->schema([
                    Section::make(__('Inactive members'))->schema([
                        TextInput::make('inactive_days')->label(__('Pause members who watched nothing for'))->numeric()->minValue(0)->maxValue(3650)->suffix(__('days'))
                            ->helperText(__('They get a mail a week before. Paused frees their seat. Last watched comes from Jellyfin/Emby, or from Tracearr (needed for Plex). 0: off.')),
                    ]),
                    Section::make(__('After access ends'))->schema([
                        TextInput::make('cleanup_days')->label(__('Delete their users on the servers after'))->numeric()->minValue(0)->maxValue(3650)->suffix(__('days'))
                            ->helperText(__('When access ends, users are paused. This deletes them on the servers (Plex: the share) after the days set; the Clubarr account stays. 0: never.')),
                    ]),
                    Section::make(__('Old data'))->columns(3)->description(__('Removed every night after the days set. 0: keep.'))->schema([
                        TextInput::make('retention_log_days')->label(__('The log'))->numeric()->minValue(0)->maxValue(3650)->suffix(__('days')),
                        TextInput::make('retention_invitations_days')->label(__('Invitations that ended or were used up'))->numeric()->minValue(0)->maxValue(3650)->suffix(__('days'))
                            ->helperText(__('Not templates.')),
                        TextInput::make('retention_requests_days')->label(__('Decided requests, closed reports, old waiting list'))->numeric()->minValue(0)->maxValue(3650)->suffix(__('days')),
                    ]),
                ]),
                Tab::make(__('Backup'))->key('backup')->icon(Heroicon::OutlinedArchiveBox)->schema(Backups::supported() ? [
                    Section::make(__('Download a backup'))
                        ->description(__('The database and the encryption key in one file, locked with a password you choose. Keep the file and the password apart; without the password nobody can read it, not even you.'))
                        ->footerActions([$this->downloadBackupAction()]),
                    Section::make(__('Automatic backups'))
                        ->description(__('Every night Clubarr copies its database to :dir. The newest :keep are kept.', ['dir' => Backups::directory(), 'keep' => Backups::KEEP]))
                        ->schema([Text::make(fn () => collect(Backups::list())->map(fn ($b) => $b['name'].' · '.Number::fileSize($b['size']).' · '.date('Y-m-d H:i', $b['time']))->implode(' | ') ?: __('None yet.'))])
                        ->footerActions([
                            Action::make('backupNow')->label(__('Make one now'))->color('gray')->icon('heroicon-m-plus')
                                ->action(function () {
                                    app(Backups::class)->automatic();
                                    Audit::log('backup.made');
                                    Notification::make()->title(__('Backup made.'))->success()->send();
                                }),
                            $this->restoreAction('restoreAutomatic'),
                        ]),
                    Section::make(__('Restore from a file'))
                        ->description(__('Replaces everything in Clubarr with the backup. The current data is copied to the automatic backups first, and everyone is signed out.'))
                        ->footerActions([$this->restoreAction('restoreFile')]),
                ] : [
                    Text::make(__('Backups here are for the built-in SQLite database. Back up your database with its own tools.')),
                ]),
                Tab::make(__('Waiting list'))->key('waitlist')->icon(Heroicon::OutlinedQueueList)->schema([
                    Select::make('waitlist_template_id')->label(__('Invitations copy'))
                        ->options(fn () => Invitation::where('from_waitlist', false)->latest()->limit(200)->get()->mapWithKeys(fn ($i) => [$i->id => ($i->label ?: $i->code_hint.'…').' · '.$i->mediaServers()->pluck('name')->implode(', ')])->all())
                        ->placeholder(__('Off'))
                        ->helperText(__('When a server with "Members at most" has room, the first in line gets an invitation by mail, valid 48 hours. The public page is /waitlist.').' '.__('Servers, libraries and limits are taken from this invitation. Empty: no waiting list.')),
                ]),
            ]),
        ]);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->label(__('Save'))->submit('save'),
                ])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $was = app(SiteSettings::class)->get('admin_2fa_required');
        $data['admin_2fa_required'] = ! empty($data['admin_2fa_required']) ? '1' : '0';
        $data['update_check'] = ! empty($data['update_check']) ? '1' : '0';
        $data['apply_enabled'] = ! empty($data['apply_enabled']) ? '1' : '0';
        $data['oidc_enabled'] = ! empty($data['oidc_enabled']) ? '1' : '0';
        $data['member_invites_approval'] = ! empty($data['member_invites_approval']) ? '1' : '0';
        $data['link_existing'] = ! empty($data['link_existing']) ? '1' : '0';
        $data['episode_alerts'] = ! empty($data['episode_alerts']) ? '1' : '0';
        $data['status_page'] = ! empty($data['status_page']) ? '1' : '0';
        $data['wishes_enabled'] = ! empty($data['wishes_enabled']) ? '1' : '0';
        $data['club_posts'] = ! empty($data['club_posts']) ? '1' : '0';
        $data['push_enabled'] = ! empty($data['push_enabled']) ? '1' : '0';
        $data['switch_servers'] = implode(',', array_map('intval', (array) ($data['switch_servers'] ?? [])));
        $data['apply_packages'] = json_encode(array_values(array_map(fn ($p) => ['label' => (string) ($p['label'] ?? ''), 'description' => (string) ($p['description'] ?? ''), 'template_id' => (int) ($p['template_id'] ?? 0)],
            array_filter((array) ($data['apply_packages'] ?? []), 'is_array')))) ?: '[]';
        $data['oidc_members'] = ! empty($data['oidc_members']) ? '1' : '0';
        $data['login_alerts'] = ! empty($data['login_alerts']) ? '1' : '0';
        foreach (SiteSettings::SECRET as $secret) {
            if (blank($data[$secret] ?? null)) {
                unset($data[$secret]); // empty: keep the stored one
            }
        }
        app(SiteSettings::class)->set($data);
        Audit::log('settings.saved', null, ['keys' => array_keys($data)]);
        if ($was !== $data['admin_2fa_required']) {
            Audit::log($data['admin_2fa_required'] === '1' ? 'security.admin_2fa_required' : 'security.admin_2fa_optional');
        }
        Notification::make()->title(__('Saved.'))->success()->send();
    }

    private function downloadBackupAction(): Action
    {
        return Action::make('downloadBackup')->label(__('Download a backup'))->icon('heroicon-m-arrow-down-tray')
            ->modalDescription(__('Choose a password for the file. It is not saved anywhere: write it down.'))
            ->schema([
                TextInput::make('password')->label(__('Password for the file'))->password()->revealable()->required()->minLength(10)->maxLength(200)->same('password_confirmation'),
                TextInput::make('password_confirmation')->label(__('Password again'))->password()->revealable()->required()->dehydrated(false),
            ])
            ->action(function (array $data) {
                $file = app(Backups::class)->export((string) $data['password']);
                Audit::log('backup.downloaded');

                return response()->streamDownload(function () use ($file) {
                    echo $file;
                }, 'clubarr-backup-'.now()->format('Y-m-d').'.clubarr', ['Content-Type' => 'application/octet-stream']);
            });
    }

    /** Restore from an automatic backup or an uploaded file; afterwards everyone, this admin too, signs in again. */
    private function restoreAction(string $name): Action
    {
        $fromFile = $name === 'restoreFile';

        return Action::make($name)->label($fromFile ? __('Restore from a file') : __('Restore one'))->color('danger')->icon('heroicon-m-arrow-uturn-left')
            ->visible(fn () => $fromFile || Backups::list() !== [])
            ->modalDescription(__('Everything in Clubarr is replaced by the backup. The current data is copied to the automatic backups first.'))
            ->schema(array_merge($fromFile ? [
                FileUpload::make('file')->label(__('Backup file (.clubarr)'))->required()->storeFiles(false)->maxSize(512000),
                TextInput::make('password')->label(__('The file\'s password'))->password()->revealable()->required()->maxLength(200),
            ] : [
                Select::make('backup')->label(__('Backup'))->required()
                    ->options(fn () => collect(Backups::list())->mapWithKeys(fn ($b) => [$b['name'] => $b['name'].' · '.date('Y-m-d H:i', $b['time'])])->all()),
            ], [
                Checkbox::make('understood')->label(__('I understand that everything is replaced, and that everyone is signed out.'))->accepted(),
            ]))
            ->action(function (array $data) use ($fromFile) {
                $who = Auth::user()?->email;
                try {
                    $fromFile
                        ? app(Backups::class)->restoreFile($data['file'] instanceof TemporaryUploadedFile ? (string) $data['file']->get() : '', (string) $data['password'])
                        : app(Backups::class)->restoreAutomatic((string) $data['backup']);
                } catch (\RuntimeException $e) {
                    Notification::make()->title(__('Not restored'))->body($e->getMessage())->danger()->persistent()->send();

                    return null;
                }
                // The signed-in user belongs to the old data: sign out (before logging, so no old ID is used).
                Filament::auth()->logout();
                Audit::log('backup.restored', null, ['by' => $who, 'from' => $fromFile ? 'file' : (string) $data['backup']]);
                session()->invalidate();
                session()->regenerateToken();

                return redirect()->to(Filament::getLoginUrl());
            });
    }
}
