<?php

namespace App\Filament\Admin\Resources\SitePages;

use App\Filament\Admin\Concerns\FullAdminsOnly;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\SitePages\Pages\CreateSitePage;
use App\Filament\Admin\Resources\SitePages\Pages\EditSitePage;
use App\Filament\Admin\Resources\SitePages\Pages\ListSitePages;
use App\Models\SitePage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** The admin's own public pages ("About us", "Rules"). */
class SitePageResource extends Resource
{
    use FullAdminsOnly;

    protected static ?string $model = SitePage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Site;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'pages';

    public static function getModelLabel(): string
    {
        return __('page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pages');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label(__('Title'))->required()->maxLength(120)->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, Set $set, ?SitePage $record) => $record === null ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->label(__('Address'))->required()->maxLength(60)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')->unique(ignoreRecord: true)
                    ->prefix(url('/p').'/')->helperText(__('Small letters, digits and dashes.')),
                MarkdownEditor::make('body')->label(__('Text'))->required()->maxLength(50000)->columnSpanFull()->disableToolbarButtons(['attachFiles', 'codeBlock'])
                    ->helperText(__('Headings, bold, lists, links and pictures (![text](address) with an address from Site → Pictures). HTML is shown as text.')),
                Toggle::make('published')->label(__('Published'))->helperText(__('Off: only you can see it here.')),
                Toggle::make('in_menu')->label(__('In the menu at the top'))->default(true),
                TextInput::make('sort')->label(__('Order in the menu'))->numeric()->minValue(0)->maxValue(1000)->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label(__('Title'))->weight('medium')->searchable()->description(fn (SitePage $p) => '/p/'.$p->slug),
            IconColumn::make('published')->label(__('Published'))->boolean(),
            IconColumn::make('in_menu')->label(__('In the menu'))->boolean(),
        ])
            ->defaultSort('sort')
            ->recordActions([
                Action::make('open')->label(__('Open'))->icon('heroicon-m-arrow-top-right-on-square')->color('gray')
                    ->visible(fn (SitePage $p) => $p->published)->url(fn (SitePage $p) => route('site-page', ['slug' => $p->slug]), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSitePages::route('/'), 'create' => CreateSitePage::route('/create'), 'edit' => EditSitePage::route('/{record}/edit')];
    }
}
