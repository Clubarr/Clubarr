<?php

namespace App\Filament\Admin\Resources\SentMails;

use App\Filament\Admin\Concerns\FullAdminsOnly;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\SentMails\Pages\ListSentMails;
use App\Models\SentMail;
use App\Services\Audit;
use App\Services\MailLog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Throwable;

/** The mail log: read only, full admins only. */
class SentMailResource extends Resource
{
    use FullAdminsOnly;

    protected static ?string $model = SentMail::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?int $navigationSort = 40;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Mail;

    protected static ?string $slug = 'mail-log';

    public static function getModelLabel(): string
    {
        return __('sent mail');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Mail log');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('subject')->label(__('Subject'))->weight('medium')->wrap()->searchable(['subject', 'to'])
                ->description(fn (SentMail $m) => $m->to),
            TextColumn::make('kind')->label(__('Kind'))->badge()->color('gray')->state(fn (SentMail $m) => $m->kindLabel()),
            TextColumn::make('created_at')->label(__('Sent'))->dateTime('j M Y, H:i')->sortable(),
            IconColumn::make('kept')->label(__('Words kept'))->boolean()->state(fn (SentMail $m) => (bool) $m->getAttribute('has_words'))->visibleFrom('md'),
        ])
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->select(['id', 'user_id', 'to', 'subject', 'kind', 'created_at'])
                ->selectRaw('(html is not null or text is not null) as has_words'))
            ->filters([
                SelectFilter::make('kind')->label(__('Kind'))
                    ->options(fn () => SentMail::query()->distinct()->whereNotNull('kind')->pluck('kind')->mapWithKeys(fn ($k) => [$k => (new SentMail(['kind' => $k]))->kindLabel()])->all()),
                SelectFilter::make('user_id')->label(__('Member'))->relationship('user', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('read')->label(__('Read'))->icon('heroicon-m-eye')->color('gray')
                    ->visible(fn (SentMail $m) => (bool) $m->getAttribute('has_words'))
                    ->modalHeading(fn (SentMail $m) => $m->subject)->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                    ->modalContent(fn (SentMail $m) => self::preview(SentMail::findOrFail($m->id))),
                Action::make('resend')->label(__('Send again'))->icon('heroicon-m-arrow-path')->color('gray')
                    ->visible(fn (SentMail $m) => (bool) $m->getAttribute('has_words'))
                    ->requiresConfirmation()->modalDescription(fn (SentMail $m) => __('The same mail goes to :to again.', ['to' => $m->to]))
                    ->action(function (SentMail $m) {
                        if (RateLimiter::tooManyAttempts('mail-resend:'.Auth::id(), 20)) {
                            Notification::make()->title(__('Too many, try again later.'))->danger()->send();

                            return;
                        }
                        RateLimiter::hit('mail-resend:'.Auth::id(), 3600);
                        try {
                            app(MailLog::class)->resend(SentMail::findOrFail($m->id));
                            Audit::log('mail.resent', $m->user, ['to' => $m->to, 'subject' => $m->subject]);
                            Notification::make()->title(__('Sent to :email.', ['email' => $m->to]))->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title(__('The mail could not be sent'))->body(mb_substr($e->getMessage(), 0, 300))->danger()->send();
                        }
                    }),
            ]);
    }

    /** The mail in a sandboxed frame: no scripts, no access to this page. */
    private static function preview(SentMail $mail): HtmlString
    {
        if ($mail->html !== null) {
            return new HtmlString('<iframe sandbox="" referrerpolicy="no-referrer" style="width:100%;height:65vh;border:0;border-radius:12px;background:#fff" srcdoc="'.e($mail->html).'"></iframe>');
        }

        return new HtmlString('<pre style="white-space:pre-wrap;font:inherit">'.e((string) $mail->text).'</pre>');
    }

    public static function getPages(): array
    {
        return ['index' => ListSentMails::route('/')];
    }
}
