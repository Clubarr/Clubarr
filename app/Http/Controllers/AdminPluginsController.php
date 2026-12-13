<?php

namespace App\Http\Controllers;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\Manifest;
use App\Plugins\Marketplace;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Plugins\Semver;
use App\Plugins\Trust;
use App\Plugins\Widgets;
use App\Services\Audit;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use App\Services\Theme;
use App\Services\ThemeStudio;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/** The Plugin Manager: installed plugins, the ones shipped with Clubarr, built-in integrations, and each plugin's settings. */
final class AdminPluginsController
{
    public function __construct(private PluginManager $plugins) {}

    public function index(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $installed = Plugin::query()->orderBy('name')->get();
        $bundled = $this->bundled();
        $layout = StudioLayout::for($admin, 'plugins');
        $layout['urls'] += $this->urls();

        return Inertia::render('AdminPlugins', $layout + [
            'installed' => $installed->map(fn (Plugin $p) => $this->row($p, $bundled[$p->id] ?? null))->values(),
            'bundled' => collect($bundled)->reject(fn ($m, $id) => $installed->contains('id', $id))->map(fn (Manifest $m) => $this->manifestRow($m) + [
                'install' => route('filament.admin.studio.plugins.bundled', ['id' => $m->id()]),
            ])->values(),
            'builtIn' => $this->builtIn(),
            'safeMode' => Plugins::safeMode(),
            'safeModeByEnv' => (bool) config('plugins.safe_mode'),
            'path' => Plugins::path(),
            'uploadLimitMb' => round(min((int) config('plugins.max_package_bytes'), (int) UploadedFile::getMaxFilesize()) / 1048576, 1),
            'permissions' => Manifest::PERMISSIONS,
            'themes' => $installed->where('type', 'theme')->map(fn (Plugin $p) => ['id' => $p->id, 'name' => $p->name, 'state' => $p->state, 'base' => $p->manifest['theme']['base'] ?? null,
                'tokens' => $p->manifest['theme']['tokens'] ?? []])->values(),
            'activeTheme' => Theme::plugin()?->id,
            'themeStudioDraft' => ThemeStudio::savedDraft(),
            'themeStudioDraftInvalid' => ThemeStudio::savedDraftInvalid(),
            'themeStudioSettings' => Theme::previewSettings(),
            'themeStudioSources' => $this->studioSources($installed, $bundled),
            'themeSelections' => collect(Theme::SCOPES)->mapWithKeys(fn (string $scope) => [$scope => Theme::selection($scope)])->all(),
            'themeIntensity' => Theme::motionIntensity(),
            'themeButtonStyles' => ['member' => Theme::buttonStyleOverride('member'), 'public' => Theme::buttonStyleOverride('public')],
            'themeEffects' => collect(['glow', 'glass', 'motion', 'posters'])->mapWithKeys(fn (string $effect) => [$effect => app(SiteSettings::class)->get('theme_'.$effect) !== '0'])->all(),
            'widgets' => app(Widgets::class)->available(),
            'widgetLayout' => Widgets::layout(),
        ]);
    }

    /**
     * @param  iterable<Plugin>  $installed
     * @param  array<string, Manifest>  $bundled
     * @return list<array{id: string, name: string, version: string, draft: string}>
     */
    private function studioSources(iterable $installed, array $bundled): array
    {
        $sources = [];
        $seen = [];
        foreach ($installed as $plugin) {
            $seen[$plugin->id] = true;
            $draft = ThemeStudio::draftFromManifest($plugin->manifest);
            if ($draft !== null) {
                $sources[] = ['id' => $plugin->id, 'name' => $plugin->name, 'version' => $plugin->version, 'draft' => $draft];
            }
        }
        foreach ($bundled as $id => $manifest) {
            if (isset($seen[$id])) {
                continue;
            }
            $draft = ThemeStudio::draftFromManifest($manifest->data);
            if ($draft !== null) {
                $sources[] = ['id' => $manifest->id(), 'name' => (string) $manifest->data['name'], 'version' => $manifest->version(), 'draft' => $draft];
            }
        }

        return $sources;
    }

    public function saveThemeDraft(Request $request): RedirectResponse
    {
        $data = $request->validate(['draft' => ['required', 'string', 'max:'.ThemeStudio::MAX_BYTES]]);
        ThemeStudio::saveDraft($data['draft']);

        return back()->with('success', __('Theme draft saved.'));
    }

    public function exportThemeDraft(Request $request): BinaryFileResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,40}$/D'],
            // Valid UTF-8 without control characters, so the manifest can be encoded.
            'name' => ['required', 'string', 'max:80', 'regex:/^[^\p{C}]+$/u'],
            'version' => ['required', 'string', 'max:50'],
        ]);
        try {
            $path = ThemeStudio::exportPackage($data['slug'], $data['name'], $data['version']);
        } catch (InvalidPlugin $e) {
            throw ValidationException::withMessages(['export' => $e->errors]);
        } catch (JsonException) {
            throw ValidationException::withMessages(['export' => __('The theme could not be exported. Check the name and version.')]);
        }

        return response()->download($path, 'studio-'.$data['slug'].'-'.$data['version'].'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }

    /** Uses a theme plugin, or Clubarr's own look again (null). */
    public function theme(Request $request): RedirectResponse
    {
        if ($request->has('scope')) {
            $data = $request->validate([
                'scope' => ['required', 'string', Rule::in(Theme::SCOPES)],
                'id' => ['required', 'string', 'max:83'],
                'version' => ['required', 'string', 'max:50'],
                'effects' => ['sometimes', 'array:glow,glass,motion,posters'],
                'effects.*' => ['required', 'boolean'],
                'intensity' => ['sometimes', 'required', 'string', Rule::in(Theme::MOTION_INTENSITIES)],
            ]);
            $plugin = Plugin::query()->whereKey($data['id'])->where('type', 'theme')->where('state', Plugin::ENABLED)->where('version', $data['version'])->first();
            if ($plugin === null || ! $plugin->manifest()->compatible() || Plugins::safeMode()) {
                throw ValidationException::withMessages(['theme' => __('Enable the compatible theme version and exit recovery mode before applying it.')]);
            }
            $values = ['theme_'.$data['scope'].'_plugin' => $plugin->id];
            if ($data['scope'] !== 'admin') {
                foreach ($data['effects'] ?? [] as $effect => $enabled) {
                    $values['theme_'.$effect] = $enabled ? '1' : '0';
                }
                if (isset($data['intensity'])) {
                    $values['theme_motion_intensity'] = $data['intensity'];
                }
            }
            app(SiteSettings::class)->set($values);
            Audit::log('plugin.theme_chosen', null, ['scope' => $data['scope'], 'theme' => $plugin->id, 'version' => $plugin->version, 'settings' => $values]);

            return back()->with('success', __('Theme applied.'));
        }
        if ($request->has('selections')) {
            $data = $request->validate([
                'selections' => ['required', 'array:admin,member,public'],
                'selections.admin' => ['required', 'string', 'max:83'],
                'selections.member' => ['required', 'string', 'max:83'],
                'selections.public' => ['required', 'string', 'max:83'],
                'buttonStyles' => ['sometimes', 'array:member,public'],
                'buttonStyles.*' => ['required', 'string', Rule::in(['inherit', ...Theme::BUTTON_STYLES])],
                'effects' => ['sometimes', 'array:glow,glass,motion,posters'],
                'effects.*' => ['required', 'boolean'],
                'intensity' => ['sometimes', 'required', 'string', Rule::in(Theme::MOTION_INTENSITIES)],
            ]);
            $values = [];
            foreach (Theme::SCOPES as $scope) {
                $id = $data['selections'][$scope];
                if (! in_array($id, ['inherit', 'default'], true) && ! Plugin::query()->whereKey($id)->where('type', 'theme')->where('state', Plugin::ENABLED)->exists()) {
                    throw ValidationException::withMessages(['theme' => __('Enable the theme plugin first.')]);
                }
                $values['theme_'.$scope.'_plugin'] = $id;
            }
            foreach ($data['buttonStyles'] ?? [] as $scope => $style) {
                $values['theme_'.$scope.'_button_style'] = $style;
            }
            foreach ($data['effects'] ?? [] as $effect => $enabled) {
                $values['theme_'.$effect] = $enabled ? '1' : '0';
            }
            if (isset($data['intensity'])) {
                $values['theme_motion_intensity'] = $data['intensity'];
            }
            app(SiteSettings::class)->set($values);
            Audit::log('plugin.theme_chosen', null, ['selections' => $data['selections'], 'effects' => $data['effects'] ?? [], 'intensity' => Theme::motionIntensity(), 'buttonStyles' => $data['buttonStyles'] ?? []]);

            return back()->with('success', __('Theme applied.'));
        }
        $id = $request->validate(['id' => ['nullable', 'string', 'max:83']])['id'] ?? null;
        if ($id !== null && ! Plugin::query()->whereKey($id)->where('type', 'theme')->where('state', Plugin::ENABLED)->exists()) {
            throw ValidationException::withMessages(['theme' => __('Enable the theme plugin first.')]);
        }
        app(SiteSettings::class)->set(['theme_plugin' => $id ?? '']);
        Audit::log('plugin.theme_chosen', null, ['theme' => $id ?? 'default']);

        return back()->with('success', $id === null ? __('Clubarr\'s own look is back.') : __('Theme applied.'));
    }

    /** The order of plugin widgets on the dashboard, and which are hidden. */
    public function widgets(Request $request): RedirectResponse
    {
        $data = $request->validate(['order' => ['present', 'array', 'max:100'], 'order.*' => ['string', 'max:150'], 'hidden' => ['present', 'array', 'max:100'], 'hidden.*' => ['string', 'max:150']]);
        app(SiteSettings::class)->set(['dashboard_widgets' => json_encode(['order' => array_values($data['order']), 'hidden' => array_values($data['hidden'])])]);
        Audit::log('plugin.widgets_arranged');

        return back()->with('success', __('Dashboard widgets saved.'));
    }

    public function show(Request $request, string $vendor, string $name): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $plugin = Plugin::query()->findOrFail($vendor.'/'.$name);
        $layout = StudioLayout::for($admin, 'plugins');
        $layout['urls'] += $this->urls() + $this->actions($plugin);
        $fields = array_map(fn (array $f) => $f + ['value' => $f['type'] === 'secret' ? null : ($plugin->config[$f['name']] ?? null),
            'set' => $f['type'] === 'secret' ? filled($plugin->config[$f['name']] ?? null) : null], (array) ($plugin->manifest['config'] ?? []));

        return Inertia::render('AdminPlugin', $layout + [
            'plugin' => $this->row($plugin, $this->bundled()[$plugin->id] ?? null) + [
                'description' => $plugin->manifest['description'] ?? null, 'author' => $plugin->manifest['author'] ?? null, 'license' => $plugin->manifest['license'] ?? null,
                'homepage' => $plugin->manifest['homepage'] ?? null, 'repository' => $plugin->manifest['repository'] ?? null, 'checksum' => $plugin->checksum,
                'installedAt' => $plugin->created_at->toIso8601String(), 'updatedAt' => $plugin->updated_at->toIso8601String(),
                'permissionList' => array_map(fn ($p) => ['key' => $p, 'label' => Manifest::PERMISSIONS[$p] ?? $p], (array) ($plugin->manifest['permissions'] ?? [])),
                'requires' => collect((array) ($plugin->manifest['requires'] ?? []))->map(fn ($c, $id) => ['id' => $id, 'constraint' => $c,
                    'ok' => ($d = Plugin::query()->find($id)) !== null && $d->state === Plugin::ENABLED && Semver::satisfies($d->version, $c)])->values(),
                'dependents' => Plugin::query()->get()->filter(fn (Plugin $p) => array_key_exists($plugin->id, (array) ($p->manifest['requires'] ?? [])))->pluck('id')->values(),
            ],
            'themePreview' => Theme::preview($plugin->manifest),
            'themePreviewSettings' => Theme::previewSettings(),
            'fields' => $fields,
            'errorLog' => DB::table('plugin_errors')->where('plugin_id', $plugin->id)->orderByDesc('id')->limit(30)->get(['message', 'context', 'created_at']),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        // Uploads are also capped by PHP and nginx (Docker: 2 MB); registry downloads are not.
        $limit = min((int) config('plugins.max_package_bytes'), (int) UploadedFile::getMaxFilesize());
        $data = $request->validate(['file' => ['required', 'file', 'max:'.intdiv($limit, 1024), 'mimetypes:application/zip,application/x-zip-compressed,application/octet-stream'],
            'signature' => ['nullable', 'string', 'max:200'], 'trust' => ['nullable', 'boolean']]);
        $plugin = $this->attempt(fn () => $this->plugins->install($request->file('file')->getRealPath(), 'upload', $data['signature'] ?? null, (bool) ($data['trust'] ?? false), $request->user()));

        return redirect()->route('filament.admin.studio.plugins.show', $this->parts($plugin))->with('success', __(':name :version installed. Enable it when you are ready.', ['name' => $plugin->name, 'version' => $plugin->version]));
    }

    /** Marketplace: plugins, themes and language packs from Clubarr and the registries the admin added. */
    public function marketplace(Request $request, Marketplace $marketplace): Response
    {
        $layout = StudioLayout::for($request->user(), 'plugins');
        $layout['urls'] += $this->urls() + ['install' => route('filament.admin.studio.plugins.marketplace.install'), 'sources' => route('filament.admin.studio.plugins.marketplace.sources'),
            'refresh' => route('filament.admin.studio.plugins.marketplace.refresh')];

        return Inertia::render('AdminMarketplace', $layout + [
            'entries' => Inertia::defer(fn () => $marketplace->entries()),
            'themePreviewSettings' => Theme::previewSettings(),
            'registries' => Marketplace::registries(),
            // Deferred: an uncached registry can take seconds to answer.
            'sources' => Inertia::defer(fn () => array_map(function (string $url) use ($marketplace) {
                $index = $marketplace->index($url);

                return ['url' => $url, 'name' => $index['name'], 'error' => $index['error'], 'count' => count($index['plugins'])];
            }, Marketplace::registries())),
            'categories' => Marketplace::CATEGORIES,
            'trustedKeys' => (string) app(SiteSettings::class)->get('plugin_trusted_keys'),
            'officialKeys' => count((array) config('plugins.trusted_keys')),
        ]);
    }

    public function marketplaceInstall(Request $request, Marketplace $marketplace): RedirectResponse
    {
        $data = $request->validate(['source' => ['required', 'string', 'max:500'], 'id' => ['required', 'string', 'max:83'], 'version' => ['required', 'string', 'max:50'], 'trust' => ['nullable', 'boolean']]);
        $plugin = $this->attempt(fn () => $marketplace->install($data['source'], $data['id'], $data['version'], (bool) ($data['trust'] ?? false), $request->user()));

        return redirect()->route('filament.admin.studio.plugins.show', $this->parts($plugin))->with('success', __(':name :version installed. Enable it when you are ready.', ['name' => $plugin->name, 'version' => $plugin->version]));
    }

    /** Registry addresses and publisher keys the admin trusts. */
    public function marketplaceSources(Request $request): RedirectResponse
    {
        $data = $request->validate(['registries' => ['nullable', 'string', 'max:5000'], 'keys' => ['nullable', 'string', 'max:5000']]);
        $urls = array_values(array_unique(array_filter(array_map('trim', explode("\n", (string) ($data['registries'] ?? ''))))));
        $keys = array_values(array_unique(array_filter(array_map('trim', explode("\n", (string) ($data['keys'] ?? ''))))));
        $errors = [];
        foreach ($urls as $url) {
            if (! preg_match('#^https://[^\s]{4,500}$#D', $url)) {
                $errors['registries'] = __(':url is not an https address.', ['url' => mb_substr($url, 0, 80)]);
            }
        }
        foreach ($keys as $key) {
            if (! Trust::validKey($key)) {
                $errors['keys'] = __('Each key is a base64 ed25519 public key (32 bytes), one per line.');
            }
        }
        if (count($urls) > 20) {
            $errors['registries'] = __('At most 20 registries.');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $before = Marketplace::registries();
        app(SiteSettings::class)->set(['plugin_registries' => implode("\n", $urls), 'plugin_trusted_keys' => implode("\n", $keys)]);
        Audit::log('plugin.sources_saved', null, ['added' => array_values(array_diff($urls, $before)), 'removed' => array_values(array_diff($before, $urls)), 'keys' => count($keys)]);

        return back()->with('success', __('Sources saved.'));
    }

    public function marketplaceRefresh(): RedirectResponse
    {
        foreach (Marketplace::registries() as $url) {
            Cache::forget('clubarr:plugin-registry:'.sha1($url));
        }

        return back()->with('success', __('Sources checked again.'));
    }

    public function installBundled(Request $request): RedirectResponse
    {
        $id = $request->string('id')->value();
        $plugin = $this->attempt(fn () => $this->plugins->installBundled($id, $request->user()));

        return redirect()->route('filament.admin.studio.plugins.show', $this->parts($plugin))->with('success', __(':name :version installed.', ['name' => $plugin->name, 'version' => $plugin->version]));
    }

    public function enable(string $vendor, string $name): RedirectResponse
    {
        $plugin = Plugin::query()->findOrFail($vendor.'/'.$name);
        $this->attempt(fn () => $this->plugins->enable($plugin));

        return back()->with('success', __(':name is on.', ['name' => $plugin->name]));
    }

    public function disable(string $vendor, string $name): RedirectResponse
    {
        $plugin = Plugin::query()->findOrFail($vendor.'/'.$name);
        $this->attempt(fn () => $this->plugins->disable($plugin));

        return back()->with('success', __(':name is off.', ['name' => $plugin->name]));
    }

    public function uninstall(Request $request, string $vendor, string $name): RedirectResponse
    {
        $plugin = Plugin::query()->findOrFail($vendor.'/'.$name);
        $this->attempt(fn () => $this->plugins->uninstall($plugin, $request->boolean('remove_data')));

        return redirect()->route('filament.admin.studio.plugins')->with('success', __(':name was removed.', ['name' => $plugin->name]));
    }

    public function configure(Request $request, string $vendor, string $name): RedirectResponse
    {
        $plugin = Plugin::query()->findOrFail($vendor.'/'.$name);
        $values = $request->validate(['values' => ['present', 'array']])['values'];
        $this->plugins->configure($plugin, $values);

        return back()->with('success', __('Settings saved.'));
    }

    /** Recovery mode from the admin (the environment variable also works when the admin can't open). */
    public function safeMode(Request $request): RedirectResponse
    {
        $on = $request->boolean('on');
        $file = Plugins::path().'/.safe-mode';
        File::ensureDirectoryExists(Plugins::path(), 0750);
        $on ? File::put($file, 'Recovery mode: plugin code does not run. Remove this file to leave it.') : File::delete($file);
        Audit::log($on ? 'plugin.safe_mode_on' : 'plugin.safe_mode_off');

        return back()->with('success', $on ? __('Recovery mode is on: no plugin code runs.') : __('Recovery mode is off.'));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function attempt(callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidPlugin $e) {
            throw ValidationException::withMessages(['plugin' => $e->errors]);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['plugin' => [__('It did not work: :reason', ['reason' => mb_substr($e->getMessage(), 0, 300)])]]);
        }
    }

    /** @return array<string, Manifest> plugins shipped with Clubarr (plugins/ in the code), by id */
    private function bundled(): array
    {
        $found = [];
        foreach (glob(base_path('plugins/*/*/plugin.json')) ?: [] as $file) {
            try {
                $manifest = Manifest::fromFile($file);
                if (! PluginManager::retired($manifest->id())) {
                    $found[$manifest->id()] = $manifest;
                }
            } catch (Throwable) {
                // A broken bundled manifest is a bug in Clubarr; the test suite checks them.
            }
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private function row(Plugin $p, ?Manifest $bundled): array
    {
        $manifest = null;
        try {
            $manifest = $p->manifest();
        } catch (Throwable) {
        }

        return ['id' => $p->id, 'name' => $p->name, 'version' => $p->version, 'type' => $p->type, 'state' => $p->state, 'verified' => $p->verified,
            'source' => $p->source, 'error' => $p->error, 'failedAt' => $p->failed_at?->toIso8601String(),
            'compatible' => $manifest?->compatible() ?? false, 'clubarr' => $p->manifest['clubarr'] ?? null,
            'update' => $bundled !== null && Semver::compare($bundled->version(), $p->version) > 0 ? ['version' => $bundled->version(), 'url' => route('filament.admin.studio.plugins.bundled', ['id' => $p->id])] : null,
            'errorCount' => DB::table('plugin_errors')->where('plugin_id', $p->id)->count(),
            'url' => route('filament.admin.studio.plugins.show', $this->parts($p))];
    }

    /** @return array<string, mixed> */
    private function manifestRow(Manifest $m): array
    {
        return ['id' => $m->id(), 'name' => $m->data['name'], 'version' => $m->version(), 'type' => $m->type(), 'description' => $m->data['description'] ?? null,
            'author' => $m->data['author'] ?? null, 'compatible' => $m->compatible(), 'permissions' => $m->permissions()];
    }

    /** @return list<array{name: string, configured: bool, status: string|null, lastError: string|null}> integrations that are part of Clubarr itself */
    private function builtIn(): array
    {
        $settings = app(SiteSettings::class);
        $health = collect(IntegrationHealth::all())->keyBy(fn ($i) => mb_strtolower($i['name']));

        return array_map(fn (array $i) => $i + ['status' => $health[mb_strtolower($i['name'])]['status'] ?? null, 'lastError' => $health[mb_strtolower($i['name'])]['last_error'] ?? null], [
            ['name' => 'Seerr', 'configured' => filled($settings->get('seerr_url'))],
            ['name' => 'Sonarr', 'configured' => filled($settings->get('sonarr_url'))],
            ['name' => 'Radarr', 'configured' => filled($settings->get('radarr_url'))],
            ['name' => 'Discord', 'configured' => filled($settings->get('discord_bot_token'))],
            ['name' => 'Tracearr', 'configured' => filled($settings->get('tracearr_url'))],
            ['name' => 'Tautulli', 'configured' => filled($settings->get('tautulli_url'))],
        ]);
    }

    /** @return array{vendor: string, name: string} */
    private function parts(Plugin $p): array
    {
        [$vendor, $name] = explode('/', $p->id, 2);

        return ['vendor' => $vendor, 'name' => $name];
    }

    /** @return array<string, string> */
    private function urls(): array
    {
        return ['plugins' => route('filament.admin.studio.plugins'), 'upload' => route('filament.admin.studio.plugins.upload'),
            'safeMode' => route('filament.admin.studio.plugins.safe-mode'), 'theme' => route('filament.admin.studio.plugins.theme'),
            'themeDraft' => route('filament.admin.studio.plugins.theme-draft'),
            'themeDraftExport' => route('filament.admin.studio.plugins.theme-draft-export'),
            'widgets' => route('filament.admin.studio.plugins.widgets'), 'marketplace' => route('filament.admin.studio.plugins.marketplace'), 'languages' => route('filament.admin.studio.settings.languages')];
    }

    /** @return array<string, string> */
    private function actions(Plugin $p): array
    {
        $parts = $this->parts($p);

        return ['enable' => route('filament.admin.studio.plugins.enable', $parts), 'disable' => route('filament.admin.studio.plugins.disable', $parts),
            'uninstall' => route('filament.admin.studio.plugins.uninstall', $parts), 'configure' => route('filament.admin.studio.plugins.configure', $parts)];
    }
}
