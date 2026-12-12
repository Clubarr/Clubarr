<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Catalogue;
use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductAvailability;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Checkout\StartCheckout;
use App\Commerce\CommerceMode;
use App\Commerce\Support\Money;
use App\Models\Invitation;
use App\Models\MemberGroup;
use App\Models\SiteImage;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Commerce → Products (architecture §9.2): products, product lines, immutable prices, storefront open or closed. */
final class CommerceCatalogueController
{
    public function __construct(private readonly CommerceMode $mode, private readonly SiteSettings $settings) {}

    public function index(Request $request, Catalogue $catalogue, ProductAvailability $availability, StartCheckout $checkout): Response
    {
        $this->enabled();
        $currency = (string) $this->settings->get('commerce_currency');
        $account = $checkout->account($currency);

        return Inertia::render('CommerceProducts', StudioLayout::for($request->user(), 'commerce-products') + [
            'currency' => $currency,
            'currencyLocked' => $catalogue->currencyLocked(),
            'storefrontOpen' => $this->mode->purchasesAllowed(),
            'canEdit' => AdminRole::can($request->user(), Permission::COMMERCE_CATALOGUE),
            'newProductId' => AdminRole::can($request->user(), Permission::COMMERCE_CATALOGUE) ? $request->session()->get('commerce_new_product') : null,
            'lines' => ProductLine::query()->orderBy('sort')->orderBy('name')->get(['id', 'name', 'sort', 'archived_at'])
                ->map(fn (ProductLine $l) => ['id' => $l->id, 'name' => $l->name, 'sort' => $l->sort, 'archived' => $l->archived_at !== null]),
            'products' => Product::query()->with(['prices' => fn ($q) => $q->latest('id')])->orderByRaw('archived_at is not null')->orderBy('sort')->orderBy('name')->get()
                ->map(fn (Product $p) => [
                    'id' => $p->public_id, 'kind' => $p->kind, 'name' => $p->name, 'description' => $p->description, 'visible' => $p->visible,
                    'active' => $p->active, 'archived' => $p->archived_at !== null, 'product_line_id' => $p->product_line_id, 'rank' => $p->rank, 'sort' => $p->sort,
                    'credits' => $p->credits, 'invitation_template_id' => $p->invitation_template_id,
                    'readiness' => $readiness = $availability->reasons($p, $currency, $account),
                    // Checkout could take the order; delivery is a separate capability (F2/F7/F8).
                    'checkoutReady' => array_values(array_filter($readiness, fn ($r) => $r['code'] !== 'no_delivery')) === [],
                    'deliveryReady' => $readiness === [],
                    'image_key' => $p->image_key, 'category' => $p->category, 'featured' => $p->featured,
                    'audience' => $p->eligibility['audience'] ?? 'all', 'max_per_member' => $p->eligibility['max_per_member'] ?? null, 'groups' => $p->eligibility['groups'] ?? [],
                    'prices' => $p->prices->map(fn (Price $price) => [
                        'id' => $price->public_id, 'amount' => $price->money()->decimal(), 'currency' => $price->currency, 'tax_mode' => $price->tax_mode,
                        'interval' => $price->interval, 'interval_count' => $price->interval_count, 'trial_days' => $price->trial_days,
                        'access_days' => $price->access_days, 'active' => $price->active,
                    ])->values(),
                ]),
            'templates' => Invitation::query()->where('is_template', true)->orderBy('label')->get(['id', 'label', 'code_hint'])
                ->map(fn (Invitation $i) => ['id' => $i->id, 'label' => $i->label ?: $i->code_hint]),
            'groups' => MemberGroup::query()->orderBy('name')->get(['id', 'name']),
            // Pictures from Website → Pictures (the app icon is not offered).
            'images' => SiteImage::query()->where('key', '!=', (string) $this->settings->get('app_icon'))->orderBy('name')->get(['key', 'name']),
            'categories' => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'options' => ['kinds' => Product::KINDS, 'visibility' => Product::VISIBILITY, 'taxModes' => Price::TAX_MODES, 'intervals' => Price::INTERVALS],
        ]);
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $this->enabled();
        $data = $request->validate(['kind' => ['required', Rule::in(Product::KINDS)]] + $this->productRules($request->input('kind')));
        $product = new Product($this->productAttributes($data) + [
            'credits' => $data['kind'] === 'credits' ? (int) $data['credits'] : null,
            'invitation_template_id' => in_array($data['kind'], ['invitation', 'gift_invitation'], true) ? (int) $data['invitation_template_id'] : null,
            'created_by' => $request->user()->id,
        ]);
        $product->kind = $data['kind'];
        $product->save();
        Audit::log('commerce.product.created', $product, ['kind' => $product->kind]);

        return back()->with('status', __('Product created.'))->with('commerce_new_product', $product->public_id);
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $this->enabled();
        $data = $request->validate($this->productRules($product->kind));
        $product->fill($this->productAttributes($data) + [
            'credits' => $product->kind === 'credits' ? (int) $data['credits'] : null,
            'invitation_template_id' => in_array($product->kind, ['invitation', 'gift_invitation'], true) ? (int) $data['invitation_template_id'] : null,
            'updated_by' => $request->user()->id,
        ]);
        $product->active = $product->active && $product->archived_at === null; // archived stays inactive
        $product->save();
        Audit::log('commerce.product.updated', $product);

        return back()->with('status', __('Product saved.'));
    }

    /** Publish (sell) or unpublish a product; drafts and unpublished products are never listed in the store. */
    public function publishProduct(Request $request, Product $product): RedirectResponse
    {
        $this->enabled();
        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];
        if ($active && $product->archived_at !== null) {
            throw ValidationException::withMessages(['product' => __('Archived products cannot be published.')]);
        }
        $product->forceFill(['active' => $active, 'updated_by' => $request->user()->id])->save();
        Audit::log($active ? 'commerce.product.published' : 'commerce.product.unpublished', $product);

        return back()->with('status', $active ? __('Product published.') : __('Product unpublished.'));
    }

    public function archiveProduct(Request $request, Product $product): RedirectResponse
    {
        $this->enabled();
        $product->forceFill(['archived_at' => now(), 'active' => false, 'updated_by' => $request->user()->id])->save();
        $product->prices()->where('active', true)->get()->each(fn (Price $p) => $p->forceFill(['active' => false])->save());
        Audit::log('commerce.product.archived', $product);

        return back()->with('status', __('Product archived.'));
    }

    public function storePrice(Request $request, Product $product): RedirectResponse
    {
        $this->enabled();
        if ($product->archived_at !== null) {
            throw ValidationException::withMessages(['product' => __('Archived products cannot get new prices.')]);
        }
        $recurring = $product->recurring();
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'tax_mode' => ['required', Rule::in(Price::TAX_MODES)],
            'interval' => $recurring ? ['required', Rule::in(Price::INTERVALS)] : ['prohibited'],
            'interval_count' => $recurring ? ['nullable', 'integer', 'min:1', 'max:12'] : ['prohibited'],
            'trial_days' => $recurring ? ['nullable', 'integer', 'min:0', 'max:365'] : ['prohibited'],
            'access_days' => $product->kind === 'access' ? ['required', 'integer', 'min:1', 'max:3650'] : ['prohibited'],
        ]);
        $currency = (string) $this->settings->get('commerce_currency');
        try {
            $money = Money::fromDecimal($data['amount'], $currency);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount in :currency with at most the currency\'s decimals.', ['currency' => $currency])]);
        }
        if ($money->minor === 0) {
            throw ValidationException::withMessages(['amount' => __('A price must be more than zero.')]);
        }
        $price = $product->prices()->create([
            'currency' => $money->currency, 'amount_minor' => $money->minor, 'tax_mode' => $data['tax_mode'],
            'interval' => $data['interval'] ?? null, 'interval_count' => (int) ($data['interval_count'] ?? 1), 'trial_days' => (int) ($data['trial_days'] ?? 0),
            'access_days' => isset($data['access_days']) ? (int) $data['access_days'] : null, 'created_by' => $request->user()->id,
        ]);
        Audit::log('commerce.price.created', $product, ['price' => $price->public_id, 'amount_minor' => $price->amount_minor, 'currency' => $price->currency]);

        return back()->with('status', __('Price added.'));
    }

    public function deactivatePrice(Price $price): RedirectResponse
    {
        $this->enabled();
        $price->forceFill(['active' => false])->save();
        Audit::log('commerce.price.deactivated', $price->product, ['price' => $price->public_id]);

        return back()->with('status', __('Price deactivated.'));
    }

    public function storeLine(Request $request): RedirectResponse
    {
        $this->enabled();
        $line = ProductLine::query()->create($request->validate(['name' => ['required', 'string', 'max:100'], 'sort' => ['nullable', 'integer', 'min:0', 'max:10000']]));
        Audit::log('commerce.product_line.created', $line);

        return back()->with('status', __('Product line created.'));
    }

    public function updateLine(Request $request, ProductLine $line): RedirectResponse
    {
        $this->enabled();
        $line->fill($request->validate(['name' => ['required', 'string', 'max:100'], 'sort' => ['nullable', 'integer', 'min:0', 'max:10000']]))->save();
        Audit::log('commerce.product_line.updated', $line);

        return back()->with('status', __('Product line saved.'));
    }

    public function archiveLine(ProductLine $line): RedirectResponse
    {
        $this->enabled();
        $line->forceFill(['archived_at' => now()])->save();
        Audit::log('commerce.product_line.archived', $line);

        return back()->with('status', __('Product line archived.'));
    }

    public function storefront(Request $request): RedirectResponse
    {
        $this->enabled();
        $open = (bool) $request->validate(['open' => ['required', 'boolean']])['open'];
        $this->settings->set(['commerce_storefront_open' => $open ? '1' : '0']);
        Audit::log('commerce.storefront.changed', null, ['open' => $open]);

        return back()->with('status', $open ? __('The storefront is open.') : __('The storefront is closed.'));
    }

    private function enabled(): void
    {
        abort_unless($this->mode->enabled(), 404);
    }

    /** @return array<string, mixed> */
    private function productRules(?string $kind): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'visible' => ['required', Rule::in(Product::VISIBILITY)],
            'product_line_id' => ['nullable', 'integer', Rule::exists('commerce_product_lines', 'id')->whereNull('archived_at')],
            'rank' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'credits' => $kind === 'credits' ? ['required', 'integer', 'min:1', 'max:100000'] : ['nullable'],
            'invitation_template_id' => in_array($kind, ['invitation', 'gift_invitation'], true)
                ? ['required', 'integer', Rule::exists('invitations', 'id')->where('is_template', true)] : ['nullable'],
            'audience' => ['required', Rule::in(['all', 'new', 'existing'])],
            'max_per_member' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'groups' => ['nullable', 'array', 'max:50'],
            'groups.*' => ['integer', Rule::exists('member_groups', 'id')],
            'active' => ['sometimes', 'boolean'],
            'image_key' => ['nullable', 'string', 'size:24', Rule::exists('site_images', 'key')],
            'category' => ['nullable', 'string', 'max:60'],
            'featured' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function productAttributes(array $data): array
    {
        return [
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'visible' => $data['visible'],
            'product_line_id' => $data['product_line_id'] ?? null, 'rank' => (int) ($data['rank'] ?? 0), 'sort' => (int) ($data['sort'] ?? 0),
            'active' => (bool) ($data['active'] ?? true),
            'image_key' => ($data['image_key'] ?? '') !== '' ? $data['image_key'] : null,
            'category' => trim((string) ($data['category'] ?? '')) !== '' ? trim((string) $data['category']) : null,
            'featured' => (bool) ($data['featured'] ?? false),
            'eligibility' => ['audience' => $data['audience'], 'max_per_member' => isset($data['max_per_member']) ? (int) $data['max_per_member'] : null,
                'groups' => array_values(array_map('intval', $data['groups'] ?? []))],
        ];
    }
}
