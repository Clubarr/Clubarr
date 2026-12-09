<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Tax\TaxRate;
use App\Commerce\Tax\TaxRates;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Services\Audit;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Commerce settings → Tax. Rates are never silently inferred from a billing country. */
final class CommerceTaxController
{
    public function index(Request $request, CommerceMode $mode): Response
    {
        abort_unless($mode->enabled(), 404);

        return Inertia::render('CommerceTax', StudioLayout::for($request->user(), 'commerce-tax') + [
            'rates' => TaxRate::query()->orderBy('country')->orderByDesc('active_from')->get()->map(fn (TaxRate $rate) => [
                'id' => $rate->id,
                'country' => $rate->country,
                'rate_percent' => sprintf('%d.%02d', intdiv($rate->rate_bp, 100), $rate->rate_bp % 100),
                'label' => $rate->label,
                'active_from' => $rate->active_from->toDateString(),
                'active_to' => $rate->active_to?->toDateString(),
                'endUrl' => route('filament.admin.studio.commerce.settings.tax.end', $rate),
            ]),
            'today' => now()->toDateString(),
            'saveUrl' => route('filament.admin.studio.commerce.settings.tax.store'),
            'settingsUrl' => route('filament.admin.studio.commerce.settings'),
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'reauthenticated' => RequireRecentAuthentication::fresh($request),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/D'],
            'rate_percent' => ['required', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/D'],
            'label' => ['required', 'string', 'max:100'],
            'active_from' => ['required', 'date_format:Y-m-d'],
            'active_to' => ['nullable', 'date_format:Y-m-d', 'after:active_from'],
        ]);
        $country = TaxRates::country($data['country']);
        [$whole, $fraction] = array_pad(explode('.', $data['rate_percent']), 2, '');
        $rateBp = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        $actor = $request->user()->id;

        $rate = DB::transaction(function () use ($data, $country, $rateBp, $actor): TaxRate {
            $this->lockEnabledCommerce();
            $end = $data['active_to'] ?? null;
            $overlap = TaxRate::query()->where('country', $country)
                ->where(fn ($query) => $query->whereNull('active_to')->orWhereDate('active_to', '>', $data['active_from']));
            if ($end !== null) {
                $overlap->whereDate('active_from', '<', $end);
            }
            if ($overlap->exists()) {
                throw ValidationException::withMessages(['active_from' => __('A tax rate already covers part of this period. End the existing rate first.')]);
            }

            return TaxRate::query()->create([
                'country' => $country, 'rate_bp' => $rateBp, 'label' => $data['label'],
                'active_from' => $data['active_from'], 'active_to' => $end, 'created_by' => $actor, 'updated_by' => $actor,
            ]);
        });
        Audit::log('commerce.tax_rate.created', $rate, ['country' => $country, 'rate_bp' => $rateBp]);

        return back()->with('status', __('Tax rate created.'));
    }

    public function end(Request $request, TaxRate $taxRate): RedirectResponse
    {
        $data = $request->validate(['active_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->toDateString()]]);
        $actor = $request->user()->id;
        $rate = DB::transaction(function () use ($taxRate, $data, $actor): TaxRate {
            $this->lockEnabledCommerce();
            $rate = TaxRate::query()->lockForUpdate()->findOrFail($taxRate->id);
            if ($rate->active_to !== null || $data['active_to'] <= $rate->active_from->toDateString()) {
                throw ValidationException::withMessages(['active_to' => __('Only an open rate can be ended, after its start date.')]);
            }
            $rate->update(['active_to' => $data['active_to'], 'updated_by' => $actor]);

            return $rate;
        });
        Audit::log('commerce.tax_rate.ended', $rate, ['country' => $rate->country, 'active_to' => $data['active_to']]);

        return back()->with('status', __('Tax rate ended.'));
    }

    /** Serialize admin rate changes, including inserts when the country has no rows yet. */
    private function lockEnabledCommerce(): void
    {
        $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
        abort_unless($enabled === '1', 404);
    }
}
