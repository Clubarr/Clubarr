<?php

namespace App\Filament\Admin\Resources\Tickets;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Tickets\Pages\ListTickets;
use App\Filament\Admin\Resources\Tickets\Pages\ViewTicket;
use App\Models\Ticket;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** Tickets: conversations with members and people who applied, with category, priority and who handles it. */
class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 30;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Members;

    public static function getModelLabel(): string
    {
        return __('ticket');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tickets');
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Ticket::where('status', 'open')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('subject')->label(__('Subject'))->weight('medium')->wrap()->searchable()
                ->description(fn (Ticket $t) => $t->who().($t->mediaServer ? ' · '.$t->mediaServer->name : '')),
            TextColumn::make('category')->label(__('Category'))->badge()->color('gray')->formatStateUsing(fn (string $state) => Ticket::categories()[$state] ?? $state),
            TextColumn::make('priority')->label(__('Priority'))->badge()->formatStateUsing(fn (string $state) => Ticket::priorities()[$state] ?? $state)
                ->color(fn (string $state) => match ($state) {
                    'high' => 'danger', 'low' => 'gray', default => 'info'
                }),
            TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state) => Ticket::statuses()[$state] ?? $state)
                ->color(fn (string $state) => match ($state) {
                    'open' => 'warning', 'answered' => 'success', default => 'gray'
                }),
            TextColumn::make('assignee.name')->label(__('Handled by'))->placeholder(__('Nobody yet')),
            TextColumn::make('last_activity_at')->label(__('Last activity'))->since()->sortable(),
        ])
            ->defaultSort('last_activity_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'mediaServer', 'assignee']))
            ->recordUrl(fn (Ticket $t) => ViewTicket::getUrl(['record' => $t]))
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(Ticket::statuses())->default('open'),
                SelectFilter::make('category')->label(__('Category'))->options(Ticket::categories()),
                SelectFilter::make('priority')->label(__('Priority'))->options(Ticket::priorities()),
                Filter::make('mine')->label(__('Handled by me'))->query(fn (Builder $query) => $query->where('assigned_to', Auth::id())),
                SelectFilter::make('assigned_to')->label(__('Handled by'))->options(fn () => User::where('is_admin', true)->orderBy('name')->pluck('name', 'id')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTickets::route('/'), 'view' => ViewTicket::route('/{record}')];
    }
}
