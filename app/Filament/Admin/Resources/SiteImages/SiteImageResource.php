<?php

namespace App\Filament\Admin\Resources\SiteImages;

use App\Filament\Admin\Concerns\FullAdminsOnly;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\SiteImages\Pages\ListSiteImages;
use App\Models\SiteImage;
use App\Services\SiteSettings;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Pictures for backgrounds, the front page and pages. Public, like the logo. */
class SiteImageResource extends Resource
{
    use FullAdminsOnly;

    protected static ?string $model = SiteImage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Site;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'pictures';

    public static function getModelLabel(): string
    {
        return __('picture');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pictures');
    }

    public static function canCreate(): bool
    {
        return false; // made by the upload action on the list
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->select(['id', 'name', 'key', 'type', 'width', 'height', 'created_at'])
                ->where('key', '!=', (string) app(SiteSettings::class)->get('app_icon')))
            ->columns([Stack::make([
                ImageColumn::make('preview')->state(fn (SiteImage $i) => $i->url())->imageHeight('9rem')->extraImgAttributes(['style' => 'object-fit:cover;width:100%;border-radius:.6rem']),
                TextColumn::make('name')->weight('medium')->searchable(),
                TextColumn::make('address')->state(fn (SiteImage $i) => '/site-images/'.$i->key)->color('gray')->size('sm')->wrap()->extraAttributes(['style' => 'overflow-wrap:anywhere;word-break:break-all'])->copyable()->copyMessage(__('Copied.'))
                    ->description(fn (SiteImage $i) => $i->width.' × '.$i->height),
            ])->space(2)])
            ->contentGrid(['sm' => 2, 'lg' => 3, 'xl' => 4])
            ->defaultSort('id', 'desc')
            ->recordActions([
                EditAction::make()->schema([TextInput::make('name')->label(__('Name'))->required()->maxLength(100)]),
                DeleteAction::make()->modalDescription(__('Where it is used (background, front page, pages), it is no longer shown.'))
                    ->after(function (SiteImage $i) {
                        if (app(SiteSettings::class)->get('bg_image') === $i->key) {
                            app(SiteSettings::class)->set(['bg_image' => '', 'bg_mode' => 'theme']);
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSiteImages::route('/')];
    }
}
