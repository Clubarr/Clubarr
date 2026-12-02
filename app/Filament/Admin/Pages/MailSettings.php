<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\NavigationGroup;
use App\Services\Imap;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * How Clubarr sends mail (SMTP), how mails end (signature), the mail log's
 * length, and the mailbox answers to tickets are read from (IMAP).
 */
class MailSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Mail;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'mail';

    private const TOGGLES = ['mail_enabled', 'imap_enabled', 'monthly_report'];

    #[Unexposed]
    public static function getNavigationLabel(): string
    {
        return __('Mail settings');
    }

    #[Unexposed]
    public function getTitle(): string
    {
        return __('Mail settings');
    }

    protected function keys(): array
    {
        return ['mail_enabled', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password', 'mail_from_address', 'mail_from_name',
            'mail_signature', 'mail_footer', 'mail_log_days', 'monthly_report',
            'imap_enabled', 'imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'imap_password', 'imap_folder'];
    }

    #[Unexposed]
    public function mount(): void
    {
        parent::mount();
        foreach (self::TOGGLES as $key) {
            $this->data[$key] = app(SiteSettings::class)->get($key) === '1';
        }
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        $kept = __('Stored encrypted. Leave empty to keep the current one.');

        return $schema->statePath('data')->components([
            Section::make(__('Sending (SMTP)'))->columns(2)->description(__('For welcome mails, password links, reminders, tickets and newsletters.'))->schema([
                Toggle::make('mail_enabled')->label(__('Send mail'))->live()->columnSpanFull(),
                TextInput::make('mail_host')->label(__('SMTP server'))->maxLength(190)->required(fn (Get $get) => $get('mail_enabled')),
                TextInput::make('mail_port')->label(__('Port'))->numeric()->minValue(1)->maxValue(65535)->required(fn (Get $get) => $get('mail_enabled')),
                Select::make('mail_encryption')->label(__('Encryption'))->options(['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => __('None')]),
                TextInput::make('mail_username')->label(__('User name'))->maxLength(190)->autocomplete('off'),
                TextInput::make('mail_password')->label(__('Password'))->password()->revealable()->maxLength(500)->autocomplete('new-password')->helperText($kept),
                TextInput::make('mail_from_address')->label(__('From address'))->email()->maxLength(190)->required(fn (Get $get) => $get('mail_enabled')),
                TextInput::make('mail_from_name')->label(__('From name'))->maxLength(100),
            ])->footerActions([
                Action::make('testMail')->label(__('Send a test mail to me'))->color('gray')->action(fn () => $this->testMail()),
            ]),
            Section::make(__('How mails look'))->description(__('Every mail has your logo (or name) and accent colour at the top.'))->schema([
                Textarea::make('mail_signature')->label(__('Signature'))->rows(3)->maxLength(500)
                    ->placeholder(__("Regards,\n:site", ['site' => app(SiteSettings::class)->get('site_name')]))->helperText(__('Under every mail. Plain text.')),
                TextInput::make('mail_footer')->label(__('Small print at the bottom'))->maxLength(200)->placeholder(__('e.g. "A private film club. Questions? Answer this mail."')),
                Toggle::make('monthly_report')->label(__('Mail full admins a report on the 1st of every month'))
                    ->helperText(__('Members, invitations, applications, tickets, wishes and how the servers did last month.')),
                TextInput::make('mail_log_days')->label(__('Keep sent mails in the mail log for'))->numeric()->minValue(0)->maxValue(365)->suffix(__('days'))
                    ->helperText(__('Stored encrypted, so you can see what was sent and send it again. 0: no log.')),
            ]),
            Section::make(__('Answers by mail (IMAP)'))->columns(2)
                ->description(__('Members and applicants can answer a ticket mail, and the answer lands in the ticket. Use a mailbox only for Clubarr (the From address): Clubarr reads its unread mails every few minutes and marks them read. Only answers from the ticket\'s own mail address are taken.'))
                ->schema([
                    Toggle::make('imap_enabled')->label(__('Read answers'))->live()->columnSpanFull(),
                    TextInput::make('imap_host')->label(__('IMAP server'))->maxLength(190)->required(fn (Get $get) => $get('imap_enabled')),
                    TextInput::make('imap_port')->label(__('Port'))->numeric()->minValue(1)->maxValue(65535)->required(fn (Get $get) => $get('imap_enabled')),
                    Select::make('imap_encryption')->label(__('Encryption'))->options(['ssl' => 'SSL/TLS (993)', 'tls' => 'STARTTLS (143)'])->required(),
                    TextInput::make('imap_folder')->label(__('Folder'))->maxLength(100)->regex('/^[\w .\/-]+$/')->placeholder('INBOX'),
                    TextInput::make('imap_username')->label(__('User name'))->maxLength(190)->autocomplete('off')->required(fn (Get $get) => $get('imap_enabled')),
                    TextInput::make('imap_password')->label(__('Password'))->password()->revealable()->maxLength(500)->autocomplete('new-password')->helperText($kept),
                ])->footerActions([
                    Action::make('testImap')->label(__('Test the mailbox'))->color('gray')->action(fn () => $this->testImap()),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach (self::TOGGLES as $key) {
            $data[$key] = ! empty($data[$key]) ? '1' : '0';
        }
        $this->store($data);
        Notification::make()->title(__('Saved.'))->success()->send();
    }

    protected function testMail(): void
    {
        $this->save();
        app(SiteMail::class)->apply();
        try {
            Mail::raw(__('This is a test from :site. Mail works.', ['site' => app(SiteSettings::class)->get('site_name')]), function ($message) {
                $message->to(Auth::user()->email)->subject(__('Test mail'));
            });
            Notification::make()->title(__('Sent to :email.', ['email' => Auth::user()->email]))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title(__('The mail could not be sent'))->body(mb_substr($e->getMessage(), 0, 300))->danger()->persistent()->send();
        }
    }

    protected function testImap(): void
    {
        $this->save();
        try {
            $unread = app(Imap::class)->test();
            Notification::make()->title(__('The mailbox works: :count unread.', ['count' => $unread]))->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title(__('Could not read the mailbox'))->body($e->getMessage())->danger()->persistent()->send();
        }
    }
}
