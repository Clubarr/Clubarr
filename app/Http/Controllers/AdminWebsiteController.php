<?php

namespace App\Http\Controllers;

use App\Models\SiteImage;
use App\Models\SitePage;
use App\Models\User;
use App\Services\Audit;
use App\Services\Backdrop;
use App\Services\Branding;
use App\Services\Landing;
use App\Services\SiteImages;
use App\Services\SiteSettings;
use App\Services\Theme;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

final class AdminWebsiteController
{
    private const LOOK = ['theme', 'animations', 'brand_color', 'font', 'bg_mode', 'bg_image', 'bg_from', 'bg_to', 'bg_everywhere', 'custom_css'];

    private const COLOR = '/^#[0-9a-f]{6}$/i';

    public function front(Request $request, SiteSettings $settings): Response
    {
        return $this->page($request, 'AdminFrontPage', 'front-page', [
            'enabled' => Landing::enabled(), 'posters' => $settings->get('landing_posters') === '1',
            'blocks' => Landing::blocks(), 'pictures' => $this->imageOptions(),
            'saveUrl' => route('filament.admin.studio.front-page.save'), 'publicUrl' => url('/'),
            'siteOpensAt' => $settings->get('landing_opens_at'), 'applicationsOpenAt' => $settings->get('apply_opens_at'),
        ]);
    }

    public function saveFront(Request $request): RedirectResponse
    {
        $this->admin($request);
        $rules = [
            'landing_enabled' => ['required', 'boolean'], 'landing_posters' => ['required', 'boolean'],
            'landing_opens_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:i:sP'],
            'apply_opens_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:i:sP'],
            'landing_blocks' => ['present', 'array', 'list', 'max:30'],
            'landing_blocks.*' => ['required', 'array:type,data'],
            'landing_blocks.*.type' => ['required', Rule::in(Landing::BLOCKS)],
            'landing_blocks.*.data' => ['present', 'array'],
        ];
        /** @var array<string, mixed> $base */
        $base = $request->validate($rules);
        $blocks = [];
        foreach ($base['landing_blocks'] as $index => $block) {
            $nested = [];
            foreach ($this->blockRules($block['type']) as $field => $fieldRules) {
                $nested['landing_blocks.'.$index.'.data.'.$field] = $fieldRules;
            }
            $data = $nested === [] ? [] : data_get($request->validate($nested), 'landing_blocks.'.$index.'.data', []);
            $blocks[] = ['type' => $block['type'], 'data' => $data];
        }
        $this->saveSettings([
            'landing_enabled' => $base['landing_enabled'] ? '1' : '0',
            'landing_posters' => $base['landing_posters'] ? '1' : '0',
            'landing_blocks' => json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ] + collect($base)->only(['landing_opens_at', 'apply_opens_at'])->map(fn ($value) => (string) $value)->all());

        return $this->done('front-page', __('Front page saved.'));
    }

    public function look(Request $request, SiteSettings $settings): Response
    {
        return $this->page($request, 'AdminWebsiteLook', 'look', [
            'settings' => collect(self::LOOK)->mapWithKeys(fn (string $key) => [
                $key => in_array($key, ['animations', 'bg_everywhere'], true) ? $settings->get($key) === '1' : $settings->get($key),
            ]),
            'themes' => Theme::options(), 'fonts' => Theme::FONTS, 'pictures' => $this->imageOptions(),
            'logo' => Branding::logoUrl(), 'icon' => SiteImage::urlFor($settings->get('app_icon')),
            'saveUrl' => route('filament.admin.studio.look.save'),
            'assetUrls' => ['logo' => route('filament.admin.studio.look.asset', 'logo'), 'icon' => route('filament.admin.studio.look.asset', 'icon')],
        ]);
    }

    public function saveLook(Request $request): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys(Theme::options()))],
            'brand_color' => ['nullable', 'regex:'.self::COLOR], 'font' => ['nullable', Rule::in(Theme::FONTS)],
            'bg_mode' => ['required', Rule::in(Backdrop::MODES)],
            'bg_image' => ['nullable', 'required_if:bg_mode,image', 'string', 'max:64', 'exists:site_images,key'],
            'bg_from' => ['nullable', 'required_if:bg_mode,gradient', 'regex:'.self::COLOR],
            'bg_to' => ['nullable', 'required_if:bg_mode,gradient', 'regex:'.self::COLOR],
            'custom_css' => ['nullable', 'string', 'max:20000'],
            'animations' => ['boolean'], 'bg_everywhere' => ['boolean'],
        ]);
        $data['animations'] = empty($data['animations']) ? '0' : '1';
        $data['bg_everywhere'] = empty($data['bg_everywhere']) ? '0' : '1';
        $this->saveSettings($data);

        return $this->done('look', __('Appearance saved.'));
    }

    public function uploadAsset(Request $request, string $asset, SiteSettings $settings, SiteImages $images): RedirectResponse
    {
        $this->admin($request);
        $limit = $asset === 'logo' ? Branding::MAX_BYTES : SiteImages::MAX_BYTES;
        $data = $request->validate(['file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.($limit / 1024)]]);
        try {
            if ($asset === 'logo') {
                Branding::storeLogo($data['file']->get());
            } else {
                DB::transaction(function () use ($data, $images, $settings): void {
                    $old = $settings->get('app_icon');
                    $icon = $images->storeIcon($data['file']->get());
                    $settings->set(['app_icon' => $icon->key]);
                    SiteImage::where('key', $old)->delete();
                });
            }
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['file' => $error->getMessage()]);
        }
        Audit::log('settings.'.$asset.'_changed');

        return $this->done('look', __('Image saved.'));
    }

    public function removeAsset(Request $request, string $asset, SiteSettings $settings): RedirectResponse
    {
        $this->admin($request);
        if ($asset === 'logo') {
            Branding::removeLogo();
        } else {
            DB::transaction(function () use ($settings): void {
                SiteImage::where('key', $settings->get('app_icon'))->delete();
                $settings->set(['app_icon' => '']);
            });
        }
        Audit::log('settings.'.$asset.'_removed');

        return $this->done('look', __('Image removed.'));
    }

    public function pages(Request $request): Response
    {
        $this->admin($request);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 120);
        $records = SitePage::select(['id', 'title', 'slug', 'published', 'in_menu', 'sort'])
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%'.$search.'%'))->orderBy('sort')->orderBy('id')
            ->paginate(20)->withQueryString()->through(fn (SitePage $page) => $page->toArray() + [
                'url' => route('filament.admin.studio.site-pages.edit', $page),
                'publicUrl' => $page->published ? route('site-page', ['slug' => $page->slug]) : null,
            ]);

        return $this->page($request, 'AdminSitePages', 'site-pages', [
            'records' => $records, 'search' => $search,
            'listUrl' => route('filament.admin.studio.site-pages'), 'createUrl' => route('filament.admin.studio.site-pages.create'),
        ]);
    }

    public function editPage(Request $request, ?SitePage $sitePage = null): Response
    {
        $this->admin($request);

        return $this->page($request, 'AdminSitePage', 'site-pages', [
            'record' => $sitePage?->only(['title', 'slug', 'body', 'published', 'in_menu', 'sort']),
            'saveUrl' => $sitePage === null ? route('filament.admin.studio.site-pages.save') : route('filament.admin.studio.site-pages.update', $sitePage),
            'publicUrl' => $sitePage?->published ? route('site-page', ['slug' => $sitePage->slug]) : null,
            'removeUrl' => $sitePage === null ? null : route('filament.admin.studio.site-pages.remove', $sitePage),
        ]);
    }

    public function savePage(Request $request, ?SitePage $sitePage = null): RedirectResponse
    {
        $this->admin($request);
        $request->mergeIfMissing(['slug' => $sitePage->slug ?? Str::slug($request->string('title')->value())]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('site_pages')->ignore($sitePage?->id)],
            'body' => ['required', 'string', 'max:50000'], 'published' => ['boolean'], 'in_menu' => ['boolean'], 'sort' => ['integer', 'between:0,1000'],
        ]);
        $sitePage ??= new SitePage;
        $sitePage->fill($data + ['published' => false, 'in_menu' => true, 'sort' => 0])->save();
        Audit::log('site.page_saved', $sitePage);
        Inertia::flash('notice', __('Page saved.'));

        return to_route('filament.admin.studio.site-pages.edit', $sitePage);
    }

    public function removePage(Request $request, SitePage $sitePage): RedirectResponse
    {
        $this->admin($request);
        $sitePage->delete();
        Audit::log('site.page_deleted', null, ['slug' => $sitePage->slug]);

        return $this->done('site-pages', __('Page deleted.'));
    }

    public function pictures(Request $request, SiteSettings $settings): Response
    {
        $this->admin($request);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $pictures = SiteImage::select(['id', 'name', 'key', 'width', 'height'])->where('key', '!=', $settings->get('app_icon'))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))->latest('id')
            ->paginate(16)->withQueryString()->through(fn (SiteImage $image) => $image->toArray() + [
                'publicUrl' => $image->url(), 'url' => route('filament.admin.studio.pictures.update', $image),
            ]);

        return $this->page($request, 'AdminSitePictures', 'pictures', [
            'records' => $pictures, 'search' => $search, 'uploadUrl' => route('filament.admin.studio.pictures.store'),
            'listUrl' => route('filament.admin.studio.pictures'),
        ]);
    }

    public function storePicture(Request $request, SiteImages $images): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.(SiteImages::MAX_BYTES / 1024)],
            'name' => ['nullable', 'string', 'max:100'],
        ]);
        try {
            $image = $images->store($data['file']->get(), $data['name'] ?? pathinfo($data['file']->getClientOriginalName(), PATHINFO_FILENAME));
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['file' => $error->getMessage()]);
        }
        Audit::log('site.picture_added', $image, ['name' => $image->name]);

        return $this->done('pictures', __('Picture uploaded.'));
    }

    public function renamePicture(Request $request, SiteImage $image, SiteSettings $settings): RedirectResponse
    {
        $this->admin($request);
        abort_if($image->key === $settings->get('app_icon'), 404);
        $image->update($request->validate(['name' => ['required', 'string', 'max:100']]));

        return $this->done('pictures', __('Picture renamed.'));
    }

    public function removePicture(Request $request, SiteImage $image, SiteSettings $settings): RedirectResponse
    {
        $this->admin($request);
        abort_if($image->key === $settings->get('app_icon'), 404);
        DB::transaction(function () use ($image, $settings): void {
            $image->delete();
            if ($settings->get('bg_image') === $image->key) {
                $settings->set(['bg_image' => '', 'bg_mode' => 'theme']);
            }
        });

        return $this->done('pictures', __('Picture deleted.'));
    }

    private function blockRules(string $type): array
    {
        $heading = ['heading' => ['nullable', 'string', 'max:120']];
        $link = 'regex:~^(https?://[^\s"\'<>\\\\]+|/(?!/)[^\s"\'<>\\\\]*)$~i';
        $color = ['nullable', 'regex:'.self::COLOR];
        $picture = ['nullable', 'string', 'max:64'];

        return match ($type) {
            'hero' => [
                'title' => ['nullable', 'string', 'max:120'], 'text' => ['nullable', 'string', 'max:2000'],
                'logo' => ['boolean'], 'buttons' => ['boolean'], 'height' => ['nullable', Rule::in(['normal', 'tall', 'full'])],
                'background' => ['nullable', Rule::in(['none', 'site', 'image', 'posters', 'gradient'])], 'image' => $picture, 'from' => $color, 'to' => $color,
            ],
            'text' => $heading + ['body' => ['nullable', 'string', 'max:10000']],
            'image' => ['image' => ['required', 'string', 'max:64'], 'caption' => ['nullable', 'string', 'max:200'], 'link' => ['nullable', 'max:300', $link], 'wide' => ['boolean']],
            'posters' => $heading + ['count' => ['nullable', Rule::in([6, 12, 18, 24])]],
            'faq' => $heading + ['items' => ['array', 'list', 'max:30'], 'items.*' => ['array:question,answer'], 'items.*.question' => ['required', 'string', 'max:200'], 'items.*.answer' => ['nullable', 'string', 'max:3000']],
            'buttons' => ['items' => ['array', 'list', 'max:6'], 'items.*' => ['array:label,url,style'], 'items.*.label' => ['required', 'string', 'max:60'],
                'items.*.url' => ['required', 'string', 'max:300', $link], 'items.*.style' => ['nullable', Rule::in(['primary', 'secondary'])]],
            'status', 'pages' => $heading,
            default => [],
        };
    }

    private function imageOptions(): array
    {
        return SiteImage::query()->where('key', '!=', app(SiteSettings::class)->get('app_icon'))->orderBy('name')->get(['name', 'key'])->all();
    }

    private function saveSettings(array $data): void
    {
        app(SiteSettings::class)->set(array_map(fn ($value) => trim((string) $value), $data));
        Audit::log('settings.saved', null, ['keys' => array_keys($data)]);
    }

    private function page(Request $request, string $component, string $current, array $data): Response
    {
        return Inertia::render($component, StudioLayout::for($this->admin($request), $current) + $data + [
            'sections' => [
                ['key' => 'front-page', 'label' => __('Front page'), 'url' => route('filament.admin.studio.front-page')],
                ['key' => 'look', 'label' => __('Appearance'), 'url' => route('filament.admin.studio.look')],
                ['key' => 'site-pages', 'label' => __('Pages'), 'url' => route('filament.admin.studio.site-pages')],
                ['key' => 'pictures', 'label' => __('Pictures'), 'url' => route('filament.admin.studio.pictures')],
            ],
        ]);
    }

    private function admin(Request $request, string $permission = Permission::WEBSITE): User
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && AdminRole::can($admin, $permission), 403);

        return $admin;
    }

    private function done(string $page, string $notice): RedirectResponse
    {
        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.'.$page);
    }
}
