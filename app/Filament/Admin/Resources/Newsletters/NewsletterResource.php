<?php

namespace App\Filament\Admin\Resources\Newsletters;

use App\Filament\Admin\Concerns\FullAdminsOnly;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Newsletters\Pages\CreateNewsletter;
use App\Filament\Admin\Resources\Newsletters\Pages\EditNewsletter;
use App\Filament\Admin\Resources\Newsletters\Pages\ListNewsletters;
use App\Jobs\SendNewsletter;
use App\Models\Newsletter;
use App\Models\User;
use App\Notifications\NewsletterMail;
use App\Services\Audit;
use App\Services\NewOnServers;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/** Newsletters to the members who asked for them. */
class NewsletterResource extends Resource
{
    use FullAdminsOnly;

    protected static ?string $model = Newsletter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?int $navigationSort = 30;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Mail;

    public static function getModelLabel(): string
    {
        return __('newsletter');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Newsletters');
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Newsletter && in_array($record->status, ['draft', 'scheduled'], true);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Newsletter && $record->status !== 'sending';
    }

    public static function form(Schema $schema): Schema
    {
        $count = SendNewsletter::recipients()->count();

        return $schema->components([
            Section::make()->description(__('Goes to the :count members who asked for it (on their page, or when they joined).', ['count' => $count]))->schema([
                TextInput::make('subject')->label(__('Subject'))->required()->maxLength(150),
                Textarea::make('body')->label(__('Text'))->required()->rows(10)->maxLength(10000)
                    ->helperText(__('Plain text. An empty line starts a new paragraph.')),
                Toggle::make('include_new')->label(__('Add what is new on their servers the last month'))
                    ->helperText(__('Each member sees only titles from their own servers and libraries.')),
                DateTimePicker::make('send_at')->label(__('Send at'))->seconds(false)->minDate(now()->startOfMinute())
                    ->helperText(__('Empty: a draft, sent when you press "Send now".')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('subject')->label(__('Subject'))->weight('medium')->wrap()->searchable(),
            TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state) => Newsletter::statuses()[$state] ?? $state)
                ->color(fn (string $state) => match ($state) {
                    'sent' => 'success', 'scheduled' => 'info', 'sending' => 'warning', default => 'gray'
                }),
            TextColumn::make('send_at')->label(__('Send at'))->dateTime('j M Y, H:i')->placeholder('—'),
            TextColumn::make('sent_at')->label(__('Sent'))->dateTime('j M Y, H:i')->placeholder('—')
                ->description(fn (Newsletter $n) => $n->sent_at ? trans_choice(':count member|:count members', $n->recipients) : null),
        ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                EditAction::make(),
                Action::make('test')->label(__('Send a test to me'))->icon('heroicon-m-beaker')->color('gray')
                    ->visible(fn (Newsletter $n) => $n->status !== 'sent')
                    ->action(fn (Newsletter $n) => self::test($n)),
                Action::make('sendNow')->label(__('Send now'))->icon('heroicon-m-paper-airplane')
                    ->visible(fn (Newsletter $n) => in_array($n->status, ['draft', 'scheduled'], true))
                    ->requiresConfirmation()
                    ->modalDescription(fn () => __('It goes to :count members now.', ['count' => SendNewsletter::recipients()->count()]))
                    ->action(function (Newsletter $n) {
                        if (app(SiteSettings::class)->get('mail_enabled') !== '1') {
                            Notification::make()->title(__('Set up mail first (Mail settings).'))->danger()->send();

                            return;
                        }
                        if (SendNewsletter::start($n)) {
                            Audit::log('newsletter.started', $n, ['subject' => $n->subject]);
                            Notification::make()->title(__('Sending.'))->success()->send();
                        }
                    }),
                DeleteAction::make(),
            ]);
    }

    private static function test(Newsletter $newsletter): void
    {
        /** @var User $me */
        $me = Auth::user();
        app(SiteMail::class)->apply();
        try {
            $items = $newsletter->include_new ? array_slice(app(NewOnServers::class)->addedSince($me, now()->subMonth()), 0, 12) : [];
            $me->notify(new NewsletterMail($newsletter, $items));
            Notification::make()->title(__('Sent to :email.', ['email' => $me->email]))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title(__('The mail could not be sent'))->body(mb_substr($e->getMessage(), 0, 300))->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => ListNewsletters::route('/'), 'create' => CreateNewsletter::route('/create'), 'edit' => EditNewsletter::route('/{record}/edit')];
    }
}
