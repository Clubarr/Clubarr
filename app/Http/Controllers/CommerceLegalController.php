<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Orders\ConsentVersions;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Models\SitePage;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class CommerceLegalController
{
    private const STARTER_PAGES = [
        'commerce-terms' => 'Terms of service',
        'commerce-refund' => 'Refund policy',
        'commerce-privacy' => 'Privacy policy',
    ];

    public function index(Request $request, CommerceMode $mode, SiteSettings $settings): Response
    {
        abort_unless($mode->enabled(), 404);

        $canCreateDrafts = AdminRole::can($request->user(), Permission::WEBSITE);

        return Inertia::render('CommerceLegal', StudioLayout::for($request->user(), 'commerce-legal') + [
            'pages' => SitePage::query()->where('published', true)->orderBy('title')->get(['id', 'title', 'slug']),
            'selection' => collect(ConsentVersions::DOCUMENTS)->mapWithKeys(fn (string $document) => [
                $document => (int) $settings->get('commerce_legal_'.$document.'_page') ?: null,
            ]),
            'canCreateDrafts' => $canCreateDrafts,
            'starterPages' => $canCreateDrafts ? SitePage::query()->whereIn('slug', array_keys(self::STARTER_PAGES))
                ->orderBy('slug')->get(['id', 'title', 'slug', 'published'])->map(fn (SitePage $page) => [
                    'title' => $page->title, 'slug' => $page->slug, 'published' => $page->published,
                    'editUrl' => route('filament.admin.studio.site-pages.edit', $page),
                ]) : [],
            'draftsUrl' => $canCreateDrafts ? route('filament.admin.studio.commerce.settings.legal.drafts') : null,
            'websiteUrl' => $canCreateDrafts ? route('filament.admin.studio.site-pages') : null,
            'saveUrl' => route('filament.admin.studio.commerce.settings.legal.save'),
            'settingsUrl' => route('filament.admin.studio.commerce.settings'),
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'reauthenticated' => RequireRecentAuthentication::fresh($request),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
        ]);
    }

    public function drafts(Request $request): RedirectResponse
    {
        abort_unless(AdminRole::can($request->user(), Permission::WEBSITE), 403);

        DB::transaction(function (): void {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            abort_unless($enabled === '1', 404);
            $created = 0;
            foreach (self::STARTER_PAGES as $slug => $title) {
                $page = SitePage::query()->firstOrCreate(['slug' => $slug], [
                    'title' => __($title),
                    'body' => __('DRAFT — not approved for publication. Replace this placeholder with your reviewed policy before publishing.'),
                    'published' => false,
                    'in_menu' => false,
                    'sort' => 0,
                ]);
                if ($page->wasRecentlyCreated) {
                    $created++;
                }
            }
            if ($created > 0) {
                Audit::log('commerce.legal_drafts.created', null, ['count' => $created]);
            }
        }, 3);

        return back()->with('status', __('Legal drafts are ready to edit. Nothing was published.'));
    }

    public function save(Request $request, SiteSettings $settings): RedirectResponse
    {
        $rules = [];
        foreach (ConsentVersions::DOCUMENTS as $document) {
            $rules[$document] = ['required', 'integer', Rule::exists('site_pages', 'id')->where('published', true)];
        }
        $data = $request->validate($rules);
        DB::transaction(function () use ($data, $settings): void {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            abort_unless($enabled === '1', 404);
            $changes = [];
            foreach (ConsentVersions::DOCUMENTS as $document) {
                $page = SitePage::query()->whereKey($data[$document])->where('published', true)->lockForUpdate()->first();
                if ($page === null) {
                    throw ValidationException::withMessages([$document => __('Select a published page.')]);
                }
                $changes['commerce_legal_'.$document.'_page'] = (string) $page->id;
            }
            $settings->set($changes);
        });
        Audit::log('commerce.legal_pages.changed', null, ['pages' => $data]);

        return back()->with('status', __('Legal pages saved.'));
    }
}
