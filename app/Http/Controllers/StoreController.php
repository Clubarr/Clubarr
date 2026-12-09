<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Checkout\StartCheckout;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Orders\Order;
use App\Commerce\Security\CheckoutAbuse;
use App\Commerce\Support\Money;
use App\Commerce\Tax\PriceQuote;
use App\Commerce\Tax\TaxRates;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** The member storefront and checkout (revision 4 §9.3, §9.4): server-priced, single item, FakeGateway until F3/F4. */
final class StoreController
{
    public function __construct(private readonly CommerceMode $mode, private readonly SiteSettings $settings, private readonly StartCheckout $checkout) {}

    public function index(Request $request): Response
    {
        $currency = $this->open();
        $products = Product::query()->where('active', true)->whereNull('archived_at')->whereIn('visible', ['public', 'members'])
            ->whereIn('kind', ['access', 'credits'])->orderBy('sort')->orderBy('name')
            ->with(['prices' => fn ($q) => $q->where('active', true)->where('currency', $currency)->orderBy('amount_minor')])->get()
            ->filter(fn (Product $p) => $p->prices->isNotEmpty())
            ->map(fn (Product $p) => ['id' => $p->public_id, 'kind' => $p->kind, 'name' => $p->name, 'description' => $p->description, 'credits' => $p->credits,
                'prices' => $p->prices->map(fn (Price $price) => ['id' => $price->public_id, 'amount' => $price->money()->decimal(), 'currency' => $price->currency,
                    'access_days' => $price->access_days])->values()])->values();

        return Inertia::render('Store', StudioLayout::for($request->user(), 'store') + ['products' => $products]);
    }

    public function show(Request $request, string $price, ConsentVersions $consents, TaxRates $taxRates): Response
    {
        $currency = $this->open();
        $model = Price::query()->with('product')->where('public_id', $price)->where('active', true)->where('currency', $currency)->firstOrFail();
        abort_if($model->product->archived_at !== null || ! $model->product->active || $model->product->visible === 'hidden', 404);
        $profile = BillingProfile::query()->where('user_id', $request->user()->id)->first();
        $quote = null;
        try {
            $quote = $profile ? PriceQuote::calculate($model, 1, Money::of(0, $currency), $profile->country, now()->toDateString(), $taxRates) : null;
        } catch (Throwable) {
            // shown as "tax cannot be calculated"; checkout itself refuses the same way
        }
        try {
            $documents = collect($consents->current())->map(fn (array $v, string $doc) => ['document' => $doc, 'title' => $v['title'], 'slug' => $v['slug'], 'hash' => $v['hash']])->values();
        } catch (InvalidArgumentException) {
            $documents = collect();
        }

        return Inertia::render('StoreCheckout', StudioLayout::for($request->user(), 'store') + [
            'product' => ['name' => $model->product->name, 'description' => $model->product->description, 'kind' => $model->product->kind, 'access_days' => $model->access_days],
            'priceId' => $model->public_id,
            'total' => ($quote === null ? $model->money() : $quote->total)->decimal(), 'currency' => $currency,
            'tax' => $quote?->tax?->decimal(), 'taxMode' => $model->tax_mode, 'taxKnown' => $quote !== null,
            'needsProfile' => $profile === null,
            'profile' => $profile ? ['name' => $profile->name, 'company' => $profile->company, 'country' => $profile->country] : null,
            'documents' => $documents, 'legalReady' => $documents->isNotEmpty(),
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function billingProfile(Request $request): RedirectResponse
    {
        $this->open();
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'company' => ['nullable', 'string', 'max:120'],
            'country' => ['required', 'string', 'size:2', 'alpha'], 'vat_id' => ['nullable', 'string', 'max:40']]);
        $profile = BillingProfile::query()->firstOrNew(['user_id' => $request->user()->id]);
        $profile->fill(['name' => $data['name'], 'company' => $data['company'] ?? null, 'country' => $data['country'], 'vat_id' => $data['vat_id'] ?? null])->save();

        return back()->with('status', __('Billing details saved.'));
    }

    public function start(Request $request, string $price, CheckoutAbuse $abuse): HttpResponse
    {
        $currency = $this->open();
        if (! $abuse->allow($request->user(), $request->ip())) {
            abort(429, __('Too many attempts. Wait a minute and try again.'));
        }
        $data = $request->validate(['accepted' => ['required', 'array', 'max:10'], 'accepted.*' => ['string', 'size:64'], 'request_key' => ['required', 'string', 'max:64']]);
        try {
            $order = $this->checkout->start($request->user(), $price, 1, $data['accepted'], $data['request_key'], $request->ip(), $currency);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['checkout' => __($e->getMessage())]);
        }
        $url = $order->gatewayAccount->gateway === 'fake'
            ? route('filament.app.store.fake-pay', $order->checkout_ref)
            : throw new \LogicException('Only the test gateway exists yet.');

        return Inertia::location($url);
    }

    public function fakePay(Request $request, string $ref): Response
    {
        $order = $this->fakeOrder($request, $ref);

        return Inertia::render('StoreFakePay', StudioLayout::for($request->user(), 'store') + [
            'paymentRef' => $ref, 'order' => $order->public_id, 'product' => (string) ($order->snapshot['product']['name'] ?? ''),
            'total' => $order->totalMoney()->decimal(), 'currency' => $order->currency,
        ]);
    }

    public function fakeComplete(Request $request, string $ref, SettleCheckout $settle): RedirectResponse
    {
        $order = $this->fakeOrder($request, $ref);
        $outcome = $request->validate(['outcome' => ['required', 'in:succeeded,failed,canceled']])['outcome'];
        FakeGateway::complete($ref, $outcome);
        $settle->settle($order);

        return to_route('filament.app.store.return', $order);
    }

    public function return(Request $request, Order $order, SettleCheckout $settle): Response
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        try {
            $status = $settle->settle($order);
        } catch (Throwable $e) {
            report($e);
            $status = $order->status; // the webhook or the expiry run settles it later
        }

        return Inertia::render('StoreReturn', StudioLayout::for($request->user(), 'store') + [
            'status' => $status, 'order' => $order->public_id, 'product' => (string) ($order->snapshot['product']['name'] ?? ''),
            'total' => $order->totalMoney()->decimal(), 'currency' => $order->currency,
        ]);
    }

    /** The shop currency while purchases are allowed and a gateway can take payments; 404 otherwise. */
    private function open(): string
    {
        $currency = (string) $this->settings->get('commerce_currency');
        abort_unless($this->mode->purchasesAllowed() && $this->checkout->account($currency) !== null, 404);

        return $currency;
    }

    private function fakeOrder(Request $request, string $ref): Order
    {
        abort_unless(in_array('fake', app(GatewayRegistry::class)->available(), true), 404);
        $order = Order::query()->where('checkout_ref', $ref)->where('user_id', $request->user()->id)->first();
        abort_if($order === null || $order->gatewayAccount?->gateway !== 'fake', 404);

        return $order;
    }
}
