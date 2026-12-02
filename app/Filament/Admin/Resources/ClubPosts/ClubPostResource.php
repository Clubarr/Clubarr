<?php

namespace App\Filament\Admin\Resources\ClubPosts;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\ClubPosts\Pages\ListClubPosts;
use App\Models\ClubPost;
use App\Services\Club;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Members' posts and comments in the club: reports first, keep or hide. */
class ClubPostResource extends Resource
{
    protected static ?string $model = ClubPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 10;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Community;

    protected static ?string $slug = 'club-posts';

    public static function getModelLabel(): string
    {
        return __('club post');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Club posts');
    }

    public static function getNavigationBadge(): ?string
    {
        $reported = ClubPost::where('reports', '>', 0)->count();

        return $reported > 0 ? (string) $reported : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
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
            TextColumn::make('body')->label(__('Text'))->wrap()->limit(300)->searchable()
                ->description(fn (ClubPost $p) => ($p->author->name ?? __('Someone who left')).($p->parent_id ? ' · '.__('comment') : '')),
            TextColumn::make('reports')->label(__('Reports'))->badge()->color(fn (int $state) => $state > 0 ? 'danger' : 'gray')->sortable(),
            TextColumn::make('hidden_at')->label(__('Hidden'))->since()->placeholder(__('Shown')),
            TextColumn::make('created_at')->label(__('When'))->since()->sortable(),
        ])
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('author')->orderByDesc('reports'))
            ->filters([
                Filter::make('reported')->label(__('Reported'))->query(fn (Builder $query) => $query->where('reports', '>', 0)),
                Filter::make('hidden')->label(__('Hidden'))->query(fn (Builder $query) => $query->whereNotNull('hidden_at')),
            ])
            ->recordActions([
                Action::make('keep')->label(__('Keep'))->icon('heroicon-m-check')->color('success')
                    ->visible(fn (ClubPost $p) => $p->reports > 0 || $p->hidden_at !== null)
                    ->action(fn (ClubPost $p) => app(Club::class)->moderate($p, true)),
                Action::make('hide')->label(__('Hide'))->icon('heroicon-m-eye-slash')->color('warning')
                    ->visible(fn (ClubPost $p) => $p->hidden_at === null)
                    ->action(fn (ClubPost $p) => app(Club::class)->moderate($p, false)),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListClubPosts::route('/')];
    }
}
