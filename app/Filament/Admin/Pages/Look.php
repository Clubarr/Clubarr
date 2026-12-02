<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\NavigationGroup;
use App\Models\SiteImage;
use App\Services\Audit;
use App\Services\Backdrop;
use App\Services\Branding;
use App\Services\SiteImages;
use App\Services\SiteSettings;
use App\Services\Theme;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * How the site looks: theme, colour, font, logo, app icon, the background
 * behind sign-in, and the admin's own CSS.
 */
class Look extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Site;

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'look';

    private const TOGGLES = ['animations', 'bg_everywhere'];

    #[Unexposed]
    public static function getNavigationLabel(): string
    {
        return __('Look');
    }

    #[Unexposed]
    public function getTitle(): string
    {
        return __('Look');
    }

    protected function keys(): array
    {
        return ['theme', 'animations', 'brand_color', 'font', 'bg_mode', 'bg_image', 'bg_from', 'bg_to', 'bg_everywhere', 'custom_css'];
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
        $pictures = fn () => SiteImage::options();

        return $schema->statePath('data')->components([
            Section::make(__('Theme and colours'))->columns(2)->schema([
                Select::make('theme')->label(__('Theme'))->options(Theme::options())->required()->columnSpanFull()
                    ->helperText(__('The look of every page, for members and admins.')),
                ColorPicker::make('brand_color')->label(__('Accent colour'))->regex('/^#[0-9a-fA-F]{6}$/')
                    ->helperText(__('Buttons and links. Empty: the theme\'s own.')),
                Select::make('font')->label(__('Font'))->placeholder(__('The theme\'s own'))->options(array_combine(Theme::FONTS, Theme::FONTS)),
                Toggle::make('animations')->label(__('Animations'))->columnSpanFull()
                    ->helperText(__('Cards and posters glide in, and confetti when someone opens an invitation and joins. Phones set to "reduce motion" never get them.')),
            ]),
            Section::make(__('Logo and app icon'))->columns(2)->schema([
                FileUpload::make('logo')->label(__('Logo'))->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(300)->storeFiles(false)
                    ->helperText(__('PNG, JPEG or WebP, at most 300 KB; shown instead of the name. A wide logo about 4 times as wide as high looks best.'))
                    ->hintAction(Action::make('removeLogo')->label(__('Remove'))->color('danger')->requiresConfirmation()
                        ->visible(fn () => Branding::logoUrl() !== null)
                        ->action(function () {
                            Branding::removeLogo();
                            Audit::log('settings.logo_removed');
                            $this->redirect(static::getUrl());
                        })),
                FileUpload::make('icon')->label(__('App icon'))->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048)->storeFiles(false)
                    ->helperText(__('Square, at least 192 × 192. In the browser tab and on phones\' home screens.'))
                    ->hintAction(Action::make('removeIcon')->label(__('Remove'))->color('danger')->requiresConfirmation()
                        ->visible(fn () => filled(app(SiteSettings::class)->get('app_icon')))
                        ->action(function () {
                            SiteImage::where('key', app(SiteSettings::class)->get('app_icon'))->delete();
                            app(SiteSettings::class)->set(['app_icon' => '']);
                            Audit::log('settings.icon_removed');
                            $this->redirect(static::getUrl());
                        })),
            ]),
            Section::make(__('Background of the sign-in page'))->columns(2)->schema([
                Select::make('bg_mode')->label(__('Background'))->required()->live()->columnSpanFull()->options([
                    'theme' => __('The theme\'s own'),
                    'image' => __('A picture'),
                    'posters' => __('Posters from the servers (no titles; anyone with the address sees them)'),
                    'gradient' => __('Two colours'),
                ]),
                Select::make('bg_image')->label(__('Picture'))->options($pictures)->visible(fn (Get $get) => $get('bg_mode') === 'image')->required(fn (Get $get) => $get('bg_mode') === 'image')
                    ->helperText(__('Upload pictures under Site → Pictures.'))->columnSpanFull(),
                ColorPicker::make('bg_from')->label(__('From'))->regex('/^#[0-9a-fA-F]{6}$/')->visible(fn (Get $get) => $get('bg_mode') === 'gradient')->required(fn (Get $get) => $get('bg_mode') === 'gradient'),
                ColorPicker::make('bg_to')->label(__('To'))->regex('/^#[0-9a-fA-F]{6}$/')->visible(fn (Get $get) => $get('bg_mode') === 'gradient')->required(fn (Get $get) => $get('bg_mode') === 'gradient'),
                Toggle::make('bg_everywhere')->label(__('Also on invitations, applying and the waiting list'))->columnSpanFull(),
            ]),
            Section::make(__('Own CSS'))->collapsible()->collapsed(fn () => blank(app(SiteSettings::class)->get('custom_css')))
                ->description(__('Added last to every page (members, admins, front page), so it wins. Only full admins can change it. Pictures and fonts from other sites are blocked; use your pictures under Site → Pictures (their address is on the picture).'))
                ->schema([
                    Textarea::make('custom_css')->hiddenLabel()->rows(10)->maxLength(20000)->extraInputAttributes(['style' => 'font-family:monospace;font-size:.85rem'])
                        ->placeholder(".fi-section { border-radius: 2rem; }\n.hero h1 { text-transform: uppercase; }"),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach (['logo' => fn (string $bytes) => Branding::storeLogo($bytes), 'icon' => fn (string $bytes) => $this->storeIcon($bytes)] as $field => $store) {
            $file = $data[$field] ?? null;
            if ($file instanceof TemporaryUploadedFile) {
                try {
                    $store((string) $file->get());
                    Audit::log($field === 'logo' ? 'settings.logo_changed' : 'settings.icon_changed');
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
            }
            unset($data[$field]);
        }
        foreach (self::TOGGLES as $key) {
            $data[$key] = ! empty($data[$key]) ? '1' : '0';
        }
        if (! in_array($data['bg_mode'] ?? '', Backdrop::MODES, true)) {
            $data['bg_mode'] = 'theme';
        }
        $this->store($data);
        Notification::make()->title(__('Saved.'))->success()->send();
        $this->redirect(static::getUrl()); // the new look on the page at once
    }

    private function storeIcon(string $bytes): void
    {
        $old = (string) app(SiteSettings::class)->get('app_icon');
        $icon = app(SiteImages::class)->storeIcon($bytes);
        app(SiteSettings::class)->set(['app_icon' => $icon->key]);
        if ($old !== '') {
            SiteImage::where('key', $old)->delete();
        }
    }
}
