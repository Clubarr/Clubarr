<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\SellerProfile;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Seller & documents (revision 4 UI §2.9, §4.9): commerce.gateways; saving needs recent authentication. */
final class CommerceDocumentsSettingsController
{
    public function index(Request $request, CommerceMode $mode, SiteSettings $settings): Response
    {
        abort_unless($mode->enabled() || $mode->obligations() !== [], 404);
        $current = SellerProfile::current();

        return Inertia::render('CommerceDocumentsSettings', StudioLayout::for($request->user(), 'commerce-settings') + [
            'profile' => $current === null ? null : $current->only(['legal_name', 'address', 'country', 'tax_id', 'email', 'receipt_prefix']) + ['activeFrom' => $current->active_from->toIso8601String()],
            'versions' => SellerProfile::query()->orderByDesc('active_from')->limit(10)->get()->map(fn (SellerProfile $p) => [
                'legalName' => $p->legal_name, 'prefix' => $p->receipt_prefix, 'activeFrom' => $p->active_from->toIso8601String(),
                'documents' => Invoice::query()->where('seller_profile_id', $p->id)->count()]),
            'retentionYears' => (int) $settings->get('commerce_document_retention_years', '5'),
            'issued' => Invoice::query()->count(),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
        ]);
    }

    /** A change is always a new version from now on; documents keep the version they were issued under. */
    public function save(Request $request, SiteSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:160'], 'address' => ['required', 'string', 'max:500'], 'country' => ['required', 'string', 'size:2', 'alpha'],
            'tax_id' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:190'],
            'receipt_prefix' => ['required', 'string', 'max:12', 'regex:/^[A-Z0-9-]+$/'], 'retention_years' => ['required', 'integer', 'min:1', 'max:30'],
        ]);
        $profile = SellerProfile::query()->create([
            'legal_name' => $data['legal_name'], 'address' => $data['address'], 'country' => strtoupper($data['country']), 'tax_id' => $data['tax_id'] ?? null,
            'email' => $data['email'] ?? null, 'receipt_prefix' => $data['receipt_prefix'], 'active_from' => now(),
        ]);
        $settings->set(['commerce_document_retention_years' => (string) $data['retention_years']]);
        Audit::log('commerce.seller_profile.saved', $profile, ['prefix' => $profile->receipt_prefix]);
        Inertia::flash('notice', __('Seller details saved. New receipts use them; earlier receipts keep theirs.'));

        return back();
    }
}
