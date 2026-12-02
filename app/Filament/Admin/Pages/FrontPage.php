<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\NavigationGroup;
use App\Models\SiteImage;
use App\Services\Landing;
use App\Services\SiteSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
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

/** The public front page: on or off, and the blocks it is made of, in order. */
class FrontPage extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Site;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'front-page';

    private const LINK = '~^(https?://[^\s"\'<>]+|/[^/\s"\'<>][^\s"\'<>]*|/)$~i';

    #[Unexposed]
    public static function getNavigationLabel(): string
    {
        return __('Front page');
    }

    #[Unexposed]
    public function getTitle(): string
    {
        return __('Front page');
    }

    protected function keys(): array
    {
        return ['landing_enabled', 'landing_posters', 'landing_blocks'];
    }

    #[Unexposed]
    public function mount(): void
    {
        $s = app(SiteSettings::class);
        $this->form->fill([
            'landing_enabled' => $s->get('landing_enabled') === '1',
            'landing_posters' => $s->get('landing_posters') === '1',
            'landing_blocks' => Landing::blocks(),
        ]);
    }

    protected function footerActions(): array
    {
        return [Action::make('view')->label(__('Open the front page'))->color('gray')->icon('heroicon-m-arrow-top-right-on-square')
            ->url(url('/'), shouldOpenInNewTab: true)->visible(fn () => Landing::enabled())];
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        $pictures = fn () => SiteImage::options();
        $heading = fn () => TextInput::make('heading')->label(__('Heading'))->maxLength(120);

        return $schema->statePath('data')->components([
            Section::make()->schema([
                Toggle::make('landing_enabled')->label(__('Show a front page to visitors'))
                    ->helperText(__('Off: the address goes straight to sign-in. Signed-in members go straight to their page either way. Your own pages (Site → Pages) work either way.')),
                Toggle::make('landing_posters')->label(__('Posters may be shown to visitors'))
                    ->helperText(__('For the "Posters" block and a posters background on top. The newest from your servers, without titles; anyone with the address sees them.')),
            ]),
            Section::make(__('Blocks'))->description(__('From the top down. Drag to change the order.'))->schema([
                Builder::make('landing_blocks')->hiddenLabel()->reorderableWithDragAndDrop()->collapsible()->blockNumbers(false)->maxItems(30)
                    ->addActionLabel(__('Add a block'))
                    ->blocks([
                        Block::make('hero')->label(__('Top (name, text and buttons)'))->icon('heroicon-o-sparkles')->columns(2)->schema([
                            TextInput::make('title')->label(__('Title'))->maxLength(120)->placeholder(fn () => app(SiteSettings::class)->get('site_name')),
                            Select::make('height')->label(__('Height'))->default('normal')->selectablePlaceholder(false)
                                ->options(['normal' => __('As the text'), 'tall' => __('Tall'), 'full' => __('The whole screen')]),
                            Textarea::make('text')->label(__('Text'))->rows(3)->maxLength(2000)->columnSpanFull(),
                            Toggle::make('logo')->label(__('Show the logo'))->default(true),
                            Toggle::make('buttons')->label(__('Sign in, apply and waiting list buttons'))->default(true),
                            Select::make('background')->label(__('Background'))->default('none')->selectablePlaceholder(false)->live()->columnSpanFull()
                                ->options(['none' => __('None'), 'site' => __('The same as sign-in (Site → Look)'), 'image' => __('A picture'), 'posters' => __('Posters from the servers'), 'gradient' => __('Two colours')]),
                            Select::make('image')->label(__('Picture'))->options($pictures)->visible(fn (Get $get) => $get('background') === 'image')->columnSpanFull(),
                            ColorPicker::make('from')->label(__('From'))->regex('/^#[0-9a-fA-F]{6}$/')->visible(fn (Get $get) => $get('background') === 'gradient'),
                            ColorPicker::make('to')->label(__('To'))->regex('/^#[0-9a-fA-F]{6}$/')->visible(fn (Get $get) => $get('background') === 'gradient'),
                        ]),
                        Block::make('text')->label(__('Text'))->icon('heroicon-o-document-text')->schema([
                            $heading(),
                            MarkdownEditor::make('body')->label(__('Text'))->maxLength(10000)->disableToolbarButtons(['attachFiles', 'codeBlock'])
                                ->helperText(__('Headings, bold, lists and links. HTML is shown as text.')),
                        ]),
                        Block::make('image')->label(__('Picture'))->icon('heroicon-o-photo')->columns(2)->schema([
                            Select::make('image')->label(__('Picture'))->options($pictures)->required()->helperText(__('Upload pictures under Site → Pictures.')),
                            TextInput::make('caption')->label(__('Caption'))->maxLength(200),
                            TextInput::make('link')->label(__('Link (optional)'))->maxLength(300)->regex(self::LINK)->placeholder('https://… or /p/about'),
                            Toggle::make('wide')->label(__('Wide')),
                        ]),
                        Block::make('posters')->label(__('Posters'))->icon('heroicon-o-film')->columns(2)->schema([
                            $heading()->placeholder(__('e.g. "New on the server"')),
                            Select::make('count')->label(__('How many'))->default('12')->selectablePlaceholder(false)->options(['6' => '6', '12' => '12', '18' => '18', '24' => '24']),
                        ]),
                        Block::make('status')->label(__('Server status'))->icon('heroicon-o-signal')->schema([$heading()->placeholder(__('Status'))]),
                        Block::make('faq')->label(__('Questions and answers'))->icon('heroicon-o-question-mark-circle')->schema([
                            $heading()->placeholder(__('Questions and answers')),
                            Repeater::make('items')->label(__('Questions'))->reorderable()->collapsible()->maxItems(30)->addActionLabel(__('Add a question'))
                                ->itemLabel(fn (array $state) => $state['question'] ?? null)
                                ->schema([
                                    TextInput::make('question')->label(__('Question'))->required()->maxLength(200),
                                    Textarea::make('answer')->label(__('Answer'))->rows(3)->maxLength(3000)->helperText(__('Markdown: **bold**, [links](https://…).')),
                                ]),
                        ]),
                        Block::make('buttons')->label(__('Buttons'))->icon('heroicon-o-cursor-arrow-rays')->schema([
                            Repeater::make('items')->label(__('Buttons'))->reorderable()->maxItems(6)->addActionLabel(__('Add a button'))->columns(3)
                                ->schema([
                                    TextInput::make('label')->label(__('Text'))->required()->maxLength(60),
                                    TextInput::make('url')->label(__('Link'))->required()->maxLength(300)->regex(self::LINK)->placeholder('https://… or /p/rules'),
                                    Select::make('style')->label(__('Style'))->default('secondary')->selectablePlaceholder(false)->options(['primary' => __('Accent colour'), 'secondary' => __('Quiet')]),
                                ]),
                        ]),
                        Block::make('join')->label(__('Sign in, apply and waiting list buttons'))->icon('heroicon-o-arrow-right-end-on-rectangle')->schema([]),
                        Block::make('pages')->label(__('Links to your pages'))->icon('heroicon-o-rectangle-stack')->schema([$heading()]),
                    ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $blocks = array_values(array_filter((array) ($data['landing_blocks'] ?? []), fn ($b) => is_array($b) && in_array($b['type'] ?? null, Landing::BLOCKS, true)));
        $this->store([
            'landing_enabled' => ! empty($data['landing_enabled']) ? '1' : '0',
            'landing_posters' => ! empty($data['landing_posters']) ? '1' : '0',
            'landing_blocks' => json_encode(array_map(fn ($b) => ['type' => $b['type'], 'data' => (array) ($b['data'] ?? [])], $blocks), JSON_UNESCAPED_UNICODE) ?: '[]',
        ]);
        Notification::make()->title(__('Saved.'))->success()->send();
    }
}
