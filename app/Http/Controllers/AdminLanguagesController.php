<?php

namespace App\Http\Controllers;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\Manifest;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Languages;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Settings → Languages: which languages are on, the site's language, new members' language, and the installed packs. */
final class AdminLanguagesController
{
    public function show(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $layout = StudioLayout::for($admin, 'languages');
        $managePlugins = AdminRole::can($admin, Permission::PLUGINS);
        $layout['urls'] += ['save' => route('filament.admin.studio.settings.languages.save'), 'plugins' => $managePlugins ? route('filament.admin.studio.plugins') : null];
        $enabled = Languages::enabled();
        $installedPacks = Plugin::query()->where('type', 'language')->orderBy('name')->get();
        $bundled = [];
        foreach (glob(base_path('plugins/*/*/plugin.json')) ?: [] as $file) {
            try {
                $manifest = Manifest::fromFile($file);
                if ($manifest->type() === 'language' && ! $installedPacks->contains('id', $manifest->id())) {
                    $bundled[] = ['id' => $manifest->id(), 'name' => $manifest->data['language']['name'], 'version' => $manifest->version(), 'code' => $manifest->data['language']['code']];
                }
            } catch (Throwable) {
            }
        }

        return Inertia::render('AdminLanguages', $layout + [
            'languages' => collect(Languages::installed())->map(fn (array $l, string $code) => ['code' => $code, 'name' => $l['name'], 'source' => $l['source'],
                'enabled' => in_array($code, $enabled, true), 'coverage' => Languages::coverage($code), 'members' => User::query()->where('locale', $code)->count()])->values(),
            'siteLanguage' => Languages::site(),
            'newMembers' => (string) app(SiteSettings::class)->get('locale_new_members'),
            'packs' => $installedPacks->map(fn (Plugin $p) => ['id' => $p->id, 'name' => $p->manifest['language']['name'] ?? $p->name, 'code' => $p->manifest['language']['code'] ?? null,
                'version' => $p->version, 'state' => $p->state, 'verified' => $p->verified,
                'url' => $managePlugins ? route('filament.admin.studio.plugins.show', ['vendor' => explode('/', $p->id)[0], 'name' => explode('/', $p->id)[1]]) : null])->values(),
            'bundledPacks' => $managePlugins ? $bundled : [],
            'installBundled' => $managePlugins ? route('filament.admin.studio.plugins.bundled') : null,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $installed = array_keys(Languages::installed());
        $data = $request->validate([
            'enabled' => ['required', 'array', 'min:1'], 'enabled.*' => ['string', 'in:'.implode(',', $installed)],
            'site' => ['required', 'string', 'in:'.implode(',', $installed)],
            'newMembers' => ['nullable', 'string', 'in:'.implode(',', $installed)],
        ]);
        $enabled = array_values(array_unique($data['enabled']));
        if (! in_array($data['site'], $enabled, true)) {
            throw ValidationException::withMessages(['site' => __('The site\'s language must be one that is on. Choose another site language before turning this one off.')]);
        }
        if (filled($data['newMembers'] ?? null) && ! in_array($data['newMembers'], $enabled, true)) {
            throw ValidationException::withMessages(['newMembers' => __('New members can only start in a language that is on.')]);
        }
        app(SiteSettings::class)->set(['languages_enabled' => implode(',', $enabled), 'locale' => $data['site'], 'locale_new_members' => $data['newMembers'] ?? '']);
        Audit::log('settings.languages_saved', null, ['enabled' => $enabled, 'site' => $data['site'], 'new_members' => $data['newMembers'] ?? null]);

        return back()->with('success', __('Languages saved. They apply at once.'));
    }
}
