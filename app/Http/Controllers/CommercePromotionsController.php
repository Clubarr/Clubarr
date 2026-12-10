<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Product;
use App\Commerce\CommerceMode;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionCode;
use App\Commerce\Promotions\PromotionRedemption;
use App\Services\Audit;
use App\Services\SiteSettings;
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
use InvalidArgumentException;

/** Products → Promotions (revision 4 UI §2.6): commerce.view reads, commerce.catalogue changes; every change is audited. */
final class CommercePromotionsController
{
    public function index(Request $request, CommerceMode $mode, SiteSettings $settings): Response
    {
        abort_unless($mode->enabled(), 404);
        $redeemed = PromotionRedemption::query()->where('commerce_promotion_redemptions.status', 'redeemed')
            ->join('commerce_orders', 'commerce_orders.id', '=', 'commerce_promotion_redemptions.order_id');
        $revenue = (clone $redeemed)->groupBy('promotion_id', 'commerce_orders.currency')
            ->selectRaw('promotion_id, commerce_orders.currency as currency, count(*) as uses, sum(commerce_orders.total_minor) as total')->get()->groupBy('promotion_id');
        $topCodes = PromotionRedemption::query()->where('status', 'redeemed')->join('commerce_promotion_codes', 'commerce_promotion_codes.id', '=', 'code_id')
            ->groupBy('commerce_promotion_redemptions.promotion_id', 'commerce_promotion_codes.code')
            ->selectRaw('commerce_promotion_redemptions.promotion_id as promotion_id, commerce_promotion_codes.code as code, count(*) as uses')->get()->groupBy('promotion_id');
        $products = Product::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'kind']);

        return Inertia::render('CommercePromotions', StudioLayout::for($request->user(), 'commerce-products') + [
            'canManage' => AdminRole::can($request->user(), Permission::COMMERCE_CATALOGUE),
            'currency' => (string) $settings->get('commerce_currency'),
            'products' => $products->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'kind' => $p->kind,
                // Gateway compatibility preview (§4.6): Clubarr computes one-time amounts; first-period mappings are unverified.
                'supported' => $p->kind !== 'subscription']),
            'promotions' => Promotion::query()->with('codes')->latest('id')->get()->map(fn (Promotion $p) => [
                'id' => $p->public_id, 'name' => $p->name, 'kind' => $p->kind, 'value' => $p->value, 'currency' => $p->currency,
                'appliesTo' => $p->applies_to ?? [], 'audience' => $p->audience, 'firstPeriodOnly' => $p->first_period_only,
                'startsAt' => $p->starts_at?->toIso8601String(), 'endsAt' => $p->ends_at?->toIso8601String(),
                'max' => $p->max_redemptions, 'used' => $p->redeemed_count, 'perCustomer' => $p->per_customer_limit, 'active' => $p->active,
                'codes' => $p->codes->map(fn (PromotionCode $c) => ['id' => $c->id, 'code' => $c->code, 'active' => $c->active])->values(),
                'revenue' => ($revenue[$p->id] ?? collect())->map(fn ($r) => ['currency' => $r->currency, 'uses' => (int) $r->uses, 'total' => number_format(((int) $r->total) / 100, 2, '.', '')])->values(),
                'topCodes' => ($topCodes[$p->id] ?? collect())->sortByDesc('uses')->take(3)->map(fn ($r) => ['code' => $r->code, 'uses' => (int) $r->uses])->values(),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, creating: true);
        $promotion = DB::transaction(function () use ($data): Promotion {
            $promotion = Promotion::query()->create($this->attributes($data));
            $this->addCodes($promotion, $data);

            return $promotion;
        });
        Audit::log('commerce.promotion.created', $promotion, ['promotion' => $promotion->public_id]);
        Inertia::flash('notice', __('Promotion created.'));

        return back();
    }

    /** Edits never change what earlier orders got: their discount is in the redemption snapshot. */
    public function update(Request $request, Promotion $promotion): RedirectResponse
    {
        $data = $this->validated($request, creating: false);
        $promotion->update($this->attributes($data));
        Audit::log('commerce.promotion.updated', $promotion, ['promotion' => $promotion->public_id]);
        Inertia::flash('notice', __('Promotion saved.'));

        return back();
    }

    public function active(Request $request, Promotion $promotion): RedirectResponse
    {
        $promotion->update(['active' => $request->boolean('active')]);
        Audit::log('commerce.promotion.'.($promotion->active ? 'activated' : 'deactivated'), $promotion, ['promotion' => $promotion->public_id]);

        return back();
    }

    public function codes(Request $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->validate(['generate' => ['nullable', 'integer', 'min:1', 'max:500'], 'codes' => ['nullable', 'string', 'max:5000']]);
        DB::transaction(fn () => $this->addCodes($promotion, $data));
        Audit::log('commerce.promotion.codes_added', $promotion, ['promotion' => $promotion->public_id]);
        Inertia::flash('notice', __('Codes added.'));

        return back();
    }

    public function deactivateCode(PromotionCode $code): RedirectResponse
    {
        $code->update(['active' => false]);
        Audit::log('commerce.promotion.code_deactivated', $code->promotion, ['code' => $code->code]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(Promotion::KINDS)],
            'value' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'applies_to' => ['nullable', 'array'], 'applies_to.*' => ['integer', 'exists:commerce_products,id'],
            'audience' => ['required', Rule::in(Promotion::AUDIENCES)],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'max_redemptions' => ['nullable', 'integer', 'min:1'], 'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'generate' => ['nullable', 'integer', 'min:0', 'max:500'], 'codes' => ['nullable', 'string', 'max:5000'],
        ]);
        if ($data['kind'] === 'percent' && ($data['value'] > 100 || floor((float) $data['value']) != $data['value'])) {
            throw ValidationException::withMessages(['value' => __('A percentage is a whole number from 1 to 100.')]);
        }
        if ($creating && (int) ($data['generate'] ?? 0) === 0 && trim((string) ($data['codes'] ?? '')) === '') {
            throw ValidationException::withMessages(['codes' => __('Add at least one code or generate some.')]);
        }

        return $data;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function attributes(array $data): array
    {
        $currency = (string) app(SiteSettings::class)->get('commerce_currency');
        $fixed = $data['kind'] === 'fixed';

        return [
            'name' => $data['name'], 'kind' => $data['kind'],
            'value' => $fixed ? (int) round((float) $data['value'] * 100) : (int) $data['value'], // shop currency in minor units (2 decimals)
            'currency' => $fixed ? $currency : null,
            'applies_to' => array_values(array_map('intval', $data['applies_to'] ?? [])) ?: null,
            'audience' => $data['audience'], 'first_period_only' => false,
            'starts_at' => $data['starts_at'] ?? null, 'ends_at' => $data['ends_at'] ?? null,
            'max_redemptions' => $data['max_redemptions'] ?? null, 'per_customer_limit' => $data['per_customer_limit'] ?? null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function addCodes(Promotion $promotion, array $data): void
    {
        $codes = array_filter(array_map(fn ($c) => PromotionCode::normalise($c), preg_split('/[\s,]+/', (string) ($data['codes'] ?? '')) ?: []));
        for ($i = 0; $i < (int) ($data['generate'] ?? 0); $i++) {
            $codes[] = strtoupper(Str::random(10));
        }
        foreach (array_unique($codes) as $code) {
            if (PromotionCode::query()->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['codes' => __('The code :code is already used.', ['code' => $code])]);
            }
            try {
                $promotion->codes()->create(['code' => $code]);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['codes' => __($e->getMessage())]);
            }
        }
    }
}
