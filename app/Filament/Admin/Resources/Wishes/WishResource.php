<?php

namespace App\Filament\Admin\Resources\Wishes;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Wishes\Pages\ListWishes;
use App\Models\Wish;
use App\Services\Wishes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What members wish for, most votes first. */
class WishResource extends Resource
{
    protected static ?string $model = Wish::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?int $navigationSort = 40;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Community;

    public static function getModelLabel(): string
    {
        return __('wish');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Wishes');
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
        $decide = fn (string $status, string $label, string $color, string $icon) => Action::make($status)->label($label)->color($color)->icon($icon)
            ->visible(fn (Wish $w) => $w->status === 'open')
            ->modalDescription(fn (Wish $w) => trans_choice('The :count member who wished for it hears about it.|The :count members who wished for it hear about it.', $w->votes))
            ->schema([Textarea::make('answer')->label(__('A few words to them (optional)'))->rows(3)->maxLength(500)])
            ->action(function (Wish $w, array $data) use ($status) {
                app(Wishes::class)->decide($w, $status, $data['answer'] ?? null);
                Notification::make()->title(__('Done.'))->success()->send();
            });

        return $table->columns([
            TextColumn::make('title')->label(__('Title'))->weight('medium')->wrap()->searchable()->description(fn (Wish $w) => $w->note),
            TextColumn::make('votes')->label(__('Votes'))->sortable()->badge()->color('primary'),
            TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state) => Wish::statuses()[$state] ?? $state)
                ->color(fn (string $state) => match ($state) {
                    'added' => 'success', 'declined' => 'gray', default => 'warning'
                }),
            TextColumn::make('user.name')->label(__('Wished by'))->placeholder('—'),
            TextColumn::make('created_at')->label(__('When'))->since()->sortable(),
        ])
            ->defaultSort('votes', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->filters([SelectFilter::make('status')->label(__('Status'))->options(Wish::statuses())->default('open')])
            ->recordActions([
                $decide('added', __('Added'), 'success', 'heroicon-m-check'),
                $decide('declined', __('Not this time'), 'gray', 'heroicon-m-x-mark'),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListWishes::route('/')];
    }
}
