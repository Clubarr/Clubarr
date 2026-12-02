<?php

namespace App\Filament\Admin\Resources\Invitations\Tables;

use App\Filament\Admin\Resources\Invitations\InvitationResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Integrations\Discord;
use App\Models\Invitation;
use App\Models\User;
use App\Services\Audit;
use App\Services\InvitationMaker;
use App\Services\InvitationProgress;
use App\Services\MemberInvites;
use App\Support\Copy;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class InvitationsTable
{
    /** Who to send a link to, and the words with it. */
    public static function sendFields(bool $withNote): array
    {
        return array_values(array_filter([
            $withNote ? TextInput::make('label')->label(__('Note'))->maxLength(100)->helperText(__('Only you see it.')) : null,
            $withNote ? DateTimePicker::make('expires_at')->label(__('Link valid until'))->seconds(false)->helperText(__('Empty: no end.')) : null,
            TextInput::make('send_to')->label(__('Mail the link to'))->email()->maxLength(190)->helperText(__('Optional.')),
            Discord::fromSettings() !== null ? TextInput::make('send_discord')->label(__('Send it on Discord to (user ID)'))->maxLength(22)->regex('/^\d{15,22}$/')->helperText(__('Optional.')) : null,
            Textarea::make('greeting')->label(__('A few words from you'))->rows(3)->maxLength(1000),
        ]));
    }

    /**
     * The invitation's progress in one line: what needs looking at first
     * (someone waiting, then someone who only opened it), and the counts.
     *
     * @return array{step: ?string, label: ?string, counts: ?string}
     */
    private static function progress(Invitation $record): array
    {
        // Per loaded record (not per ID), so nothing is kept from an earlier request.
        static $memo = null;
        $memo ??= new \WeakMap;
        if (isset($memo[$record])) {
            return $memo[$record];
        }
        $service = app(InvitationProgress::class);
        $steps = $record->progress->map(fn ($p) => $service->state($p)['step'])->countBy();
        if ($steps->isEmpty()) {
            return $memo[$record] = ['step' => null, 'label' => null, 'counts' => null];
        }
        $step = collect(['waiting', 'opened', 'done', 'gone'])->first(fn ($s) => $steps->has($s));
        $labels = ['waiting' => __('Waiting for them'), 'opened' => __('Opened the link'), 'done' => __('Done'), 'gone' => __('Removed since')];
        $counts = $steps->count() > 1 || $steps->first() > 1
            ? collect(['done', 'waiting', 'opened'])->filter(fn ($s) => $steps->has($s))->map(fn ($s) => $labels[$s].': '.$steps[$s])->implode(' · ')
            : null;

        return $memo[$record] = ['step' => $step, 'label' => $labels[$step], 'counts' => $counts];
    }

    public static function configure(Table $table): Table
    {
        return $table->columns([

            TextColumn::make('label')->label(__('Note'))->searchable()->placeholder('—')
                ->description(fn (Invitation $record) => $record->is_template ? __('Template') : ($record->code() ?? $record->code_hint.'…').($record->by_member && $record->creator ? ' · '.__('from :name', ['name' => $record->creator->name]) : '')),
            TextColumn::make('mediaServers.name')->visibleFrom('sm')->label(__('Servers'))->badge(),
            TextColumn::make('uses')->label(__('Used'))
                ->state(fn (Invitation $record) => $record->uses.' / '.($record->max_uses ?? '∞')),
            TextColumn::make('used_by')->visibleFrom('md')->label(__('Used by'))->badge()->color('gray')->placeholder('—')
                ->state(fn (Invitation $record) => $record->accounts->pluck('user.name')->filter()->unique()->values()->all())
                ->url(fn (Invitation $record) => ($u = $record->accounts->first()?->user) ? UserResource::getUrl('edit', ['record' => $u]) : null),
            TextColumn::make('progress')->visibleFrom('md')->label(__('How far'))->badge()->placeholder('—')
                ->state(fn (Invitation $record) => self::progress($record)['label'])
                ->color(fn (Invitation $record) => match (self::progress($record)['step']) {
                    'done' => 'success', 'waiting' => 'warning', 'opened' => 'info', default => 'gray'
                })
                ->description(fn (Invitation $record) => self::progress($record)['counts']),
            TextColumn::make('access_days')->visibleFrom('md')->label(__('Access'))
                ->state(fn (Invitation $record) => $record->access_days ? __(':days days', ['days' => $record->access_days]) : __('No end')),
            TextColumn::make('expires_at')->visibleFrom('lg')->label(__('Link valid until'))->dateTime('j M Y, H:i')->placeholder(__('No end'))->sortable(),
            TextColumn::make('status')->label(__('Status'))->badge()
                ->state(fn (Invitation $record) => $record->is_template ? __('Template') : ($record->problem() === null ? __('Open') : ($record->revoked_at ? __('Withdrawn') : ($record->awaiting_approval ? __('Waits for approval') : ($record->expires_at?->isPast() ? __('Expired') : ($record->max_uses !== null && $record->uses >= $record->max_uses ? __('Used up') : __('No servers')))))))
                ->color(fn (Invitation $record) => $record->problem() === null ? 'success' : ($record->awaiting_approval && $record->revoked_at === null ? 'warning' : 'gray')),
        ])
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mediaServers', 'accounts.user', 'creator', 'progress' => fn ($q) => $q->latest('opened_at')]))
            ->filters([
                Filter::make('stuck')->label(__('Someone is stuck'))
                    ->query(fn (Builder $query) => $query->whereIn('id', app(InvitationProgress::class)->stuck()->pluck('invitation_id')->unique()->all() ?: [0])),
                Filter::make('awaiting')->label(__('Waits for approval'))->query(fn (Builder $query) => $query->where('awaiting_approval', true)->whereNull('revoked_at')),
                TernaryFilter::make('open')->label(__('Open'))->queries(
                    true: fn (Builder $query) => Invitation::applyUsable($query),
                    false: fn (Builder $query) => $query->whereNot(fn (Builder $q) => Invitation::applyUsable($q)),
                ),
            ])
            ->recordActions([
                Action::make('useTemplate')->label(__('Make an invitation'))->icon(Heroicon::OutlinedPlus)->button()->size('sm')
                    ->visible(fn (Invitation $record) => $record->is_template)
                    ->modalHeading(fn (Invitation $record) => __('New invitation from ":template"', ['template' => $record->label ?: __('Template')]))
                    ->fillForm(fn (Invitation $record) => ['greeting' => $record->greeting, 'expires_at' => now()->addDays(7)->startOfHour()])
                    ->schema(self::sendFields(withNote: true))
                    ->action(function (Invitation $record, array $data, $livewire) {
                        [$settings, $pivot] = app(InvitationMaker::class)->setupOf($record);
                        $user = Auth::user();
                        [$invitation, $code] = app(InvitationMaker::class)->create(
                            ['label' => $data['label'] ?? null, 'expires_at' => $data['expires_at'] ?? null, 'greeting' => $data['greeting'] ?? null] + $settings,
                            $pivot, $user instanceof User ? $user : null);
                        InvitationResource::showCode($code, $livewire);
                        InvitationResource::sendLink($invitation, $code, $data['send_to'] ?? null, $data['send_discord'] ?? null);
                    }),
                Action::make('progress')->label(__('How far'))->icon(Heroicon::OutlinedListBullet)->iconButton()->color('gray')->tooltip(__('Who got how far'))
                    ->visible(fn (Invitation $record) => ! $record->is_template)
                    ->slideOver()->modalHeading(fn (Invitation $record) => __('Who got how far'))
                    ->modalDescription(__('From opening the link to being able to watch. Waiting: they still have to accept the Plex share, or finish their user on Silo\'s page.'))
                    ->modalContent(fn (Invitation $record) => view('filament.admin.invitation-progress', ['rows' => $record->progress()->with('user')->latest('opened_at')->limit(50)->get()]))
                    ->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                    ->extraModalFooterActions(fn (Action $action) => [
                        $action->makeModalSubmitAction('remind', ['remind' => true])->label(__('Remind those waiting'))->icon(Heroicon::OutlinedBellAlert)->color('warning'),
                        $action->makeModalSubmitAction('check', ['check' => true])->label(__('Check with the servers'))->icon(Heroicon::OutlinedArrowPath)->color('gray'),
                    ])
                    ->action(function (Invitation $record, array $arguments) {
                        $service = app(InvitationProgress::class);
                        if (! empty($arguments['check'])) {
                            $failed = $service->check($record);
                            $failed === []
                                ? Notification::make()->title(__('Checked with the servers.'))->success()->send()
                                : Notification::make()->title(__('Not every server answered'))->body(implode(', ', $failed))->warning()->send();
                        } elseif (! empty($arguments['remind'])) {
                            $count = $record->progress()->with(['user', 'invitation'])->whereNotNull('user_id')->get()->filter(fn ($p) => $service->remind($p))->count();
                            Notification::make()->title(trans_choice(':count reminded|:count reminded', $count))->body($count === 0 ? __('Nobody is waiting, or they were reminded the last day.') : null)->success()->send();
                        }
                    }),
                Action::make('copyLink')->label(__('Copy link'))->icon(Heroicon::OutlinedClipboardDocument)->iconButton()->color('gray')
                    ->tooltip(__('Copy link'))
                    ->visible(fn (Invitation $record) => $record->code() !== null && ! $record->awaiting_approval)
                    ->alpineClickHandler(fn (Invitation $record) => Copy::handler(InvitationMaker::link((string) $record->code()))),
                Action::make('approve')->label(__('Approve'))->icon(Heroicon::OutlinedCheck)->color('success')->button()->size('sm')
                    ->visible(fn (Invitation $record) => $record->awaiting_approval && $record->revoked_at === null)
                    ->modalDescription(fn (Invitation $record) => __(':name invites someone. Approved, the link works, and it is mailed if they gave an email.', ['name' => $record->creator->name ?? '?']))
                    ->requiresConfirmation()
                    ->action(function (Invitation $record) {
                        app(MemberInvites::class)->approve($record);
                        Notification::make()->title(__('Approved.'))->success()->send();
                    }),
                Action::make('decline')->label(__('Decline'))->icon(Heroicon::OutlinedXMark)->color('gray')->link()
                    ->visible(fn (Invitation $record) => $record->awaiting_approval && $record->revoked_at === null)
                    ->requiresConfirmation()
                    ->action(fn (Invitation $record) => app(MemberInvites::class)->decline($record)),
                ActionGroup::make([
                    Action::make('newCode')->label(__('New link'))->icon(Heroicon::OutlinedKey)
                        ->visible(fn (Invitation $record) => ! $record->is_template && ! $record->awaiting_approval)
                        ->modalDescription(__('The old link stops working, and you get a new one to copy.'))
                        ->schema(self::sendFields(withNote: false))
                        ->fillForm(fn (Invitation $record) => ['greeting' => $record->greeting])
                        ->action(function (Invitation $record, array $data, $livewire) {
                            $code = $record->assignCode();
                            $record->forceFill(['greeting' => $data['greeting'] ?? null, 'reminder_link' => null, 'reminded_at' => null])->save();
                            Audit::log('invitation.new_code', $record);
                            InvitationResource::showCode($code, $livewire);
                            InvitationResource::sendLink($record, $code, $data['send_to'] ?? null, $data['send_discord'] ?? null);
                        }),
                    Action::make('revoke')->label(__('Withdraw'))->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (Invitation $record) => $record->revoked_at === null && ! $record->is_template)->requiresConfirmation()
                        ->action(fn (Invitation $record) => app(InvitationMaker::class)->withdraw($record)),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('Nothing here yet'))
            ->emptyStateDescription(__('Make one, and send its link to the person you invite.'));
    }
}
