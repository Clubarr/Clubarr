<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductAvailability;
use App\Commerce\Checkout\HostedSandboxPolicy;
use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Checkout\StartCheckout;
use App\Commerce\Checkout\StoreAvailability;
use App\Commerce\Checkout\ZeroTotalFulfilment;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Membership\AccessDeliveryEligibility;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\CheckoutOrders;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderStatusView;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionCode;
use App\Commerce\Promotions\Promotions;
use App\Commerce\Security\CheckoutAbuse;
use App\Commerce\Support\Money;
use App\Commerce\Tax\PriceQuote;
use App\Commerce\Tax\TaxRates;
use App\Models\Invitation;
use App\Models\SiteImage;
use App\Services\InvitationMaker;
use App\Support\AdminRole;
use App\Support\Countries;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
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
    public function __construct(private readonly StoreAvailability $store, private readonly StartCheckout $checkout) {}

    private function testCenterUrl(Request $request): ?string
    {
        return config('clubarr.commerce_fake_gateway') && $request->user()->is_admin
            && AdminRole::can($request->user(), Permission::COMMERCE_GATEWAYS)
            ? route('filament.admin.studio.commerce.settings.test-center', [], false) : null;
    }

    public function index(Request $request, ProductAvailability $availability): Response
    {
        $store = $this->store->check();
        abort_if($store['state'] === 'off', 404);
        $admin = (bool) $request->user()->is_admin;
        $products = [];
        $notForSale = [];
        if ($store['state'] === 'open') {
            $query = Product::query()->with($this->storefrontRelations($store['currency']))->whereNull('archived_at')->where('active', true)->whereIn('visible', ['public', 'members'])
                ->orderByDesc('featured')->orderBy('product_line_id')->orderBy('rank')->orderBy('sort')->orderBy('name');
            foreach ($query->get() as $product) {
                $reasons = $availability->reasons($product, $store['currency'], $store['account'], $product->prices);
                if ($reasons === []) {
                    $prices = $availability->sellable($product->prices, $store['account']);
                    $products[] = $this->card($product, $prices);
                } elseif ($admin) {
                    $notForSale[] = ['name' => $product->name, 'kind' => ProductAvailability::kindLabel($product->kind), 'reasons' => $reasons];
                }
            }
        }

        return Inertia::render('Store', StudioLayout::for($request->user(), 'store') + [
            'state' => $store['state'],
            // Configuration details are for staff; members see a plain "not open" message.
            'reasons' => $admin ? $store['reasons'] : [],
            'products' => $products, 'notForSale' => $notForSale,
            'categories' => array_values(array_unique(array_filter(array_column($products, 'category')))),
            'testCenterUrl' => $this->testCenterUrl($request),
            'canBuy' => ! $admin, 'sandbox' => $store['account']?->environment === 'sandbox',
        ]);
    }

    /** A product's own page: description, prices and, for a product line, the comparable plans. */
    public function product(Request $request, string $product, ProductAvailability $availability): Response|RedirectResponse
    {
        $store = $this->store->check();
        abort_if($store['state'] === 'off', 404);
        if ($store['state'] !== 'open') {
            return to_route('filament.app.store.index')->with('problem', __('The store is not open right now.'));
        }
        $model = Product::query()->with($this->storefrontRelations($store['currency']))->where('public_id', $product)->firstOrFail();
        $sellable = fn (Product $p): ?array => $availability->reasons($p, $store['currency'], $store['account'], $p->prices) === []
            ? $this->card($p, $availability->sellable($p->prices, $store['account']))
            : null;
        $card = $sellable($model);
        if ($card === null || $card['prices'] === []) {
            $reasons = $availability->reasons($model, $store['currency'], $store['account'], $model->prices);

            return to_route('filament.app.store.index')->with('problem', $reasons[0]['message'] ?? __('This product is not available.'));
        }
        $compare = $model->product_line_id === null ? [] : Product::query()->with($this->storefrontRelations($store['currency']))->where('product_line_id', $model->product_line_id)
            ->whereNull('archived_at')->where('active', true)->whereIn('visible', ['public', 'members'])->orderBy('rank')->orderBy('name')->get()
            ->map(fn (Product $plan) => $plan->is($model) ? $card : $sellable($plan))->filter(fn ($c) => $c !== null && $c['prices'] !== [])->values()->all();

        return Inertia::render('StoreProduct', StudioLayout::for($request->user(), 'store') + [
            'testCenterUrl' => $this->testCenterUrl($request),
            'product' => $card, 'compare' => count($compare) > 1 ? $compare : [], 'canBuy' => ! $request->user()->is_admin,
        ]);
    }

    /** @return array<int|string, mixed> */
    private function storefrontRelations(string $currency): array
    {
        return ['line', 'prices' => fn ($query) => $query->where('active', true)->where('currency', $currency)->orderBy('amount_minor')];
    }

    public function show(Request $request, string $price, ConsentVersions $consents, TaxRates $taxRates, ProductAvailability $availability): Response|RedirectResponse
    {
        [$model, $problem] = $this->sellablePrice($price, $availability);
        if ($problem !== null) {
            return to_route('filament.app.store.index')->with('problem', $problem);
        }
        $currency = $model->currency;
        $profile = BillingProfile::query()->where('user_id', $request->user()->id)->first();
        $quote = null;
        try {
            $quote = $profile ? PriceQuote::calculate($model, 1, Money::of(0, $currency), $profile->country, now()->toDateString(), $taxRates) : null;
        } catch (Throwable) {
            // shown as "tax cannot be calculated"; checkout itself refuses the same way
        }
        $documents = collect($consents->current())->map(fn (array $v, string $doc) => ['document' => $doc, 'title' => $v['title'], 'slug' => $v['slug'], 'hash' => $v['hash']])->values();

        $accountBlock = CheckoutOrders::accountBlockReason($request->user())
            ?? AccessDeliveryEligibility::purchaseBlockReason($request->user(), $model->product->kind);

        return Inertia::render('StoreCheckout', StudioLayout::for($request->user(), 'store') + [
            'product' => ['name' => $model->product->name, 'description' => $model->product->description, 'kind' => $model->product->kind, 'access_days' => $model->access_days],
            'priceId' => $model->public_id,
            'subtotal' => ($quote === null ? $model->money() : $quote->subtotal)->decimal(),
            'total' => ($quote === null ? $model->money() : $quote->total)->decimal(), 'currency' => $currency,
            'tax' => $quote?->tax?->decimal(), 'taxMode' => $model->tax_mode, 'taxKnown' => $quote !== null,
            'promotionsAvailable' => Promotion::query()->where('active', true)->exists(),
            'taxLabel' => $quote !== null && $quote->taxSnapshot['rate_bp'] !== null
                ? ($quote->taxSnapshot['label'] ?? __('Tax')).' ('.rtrim(rtrim(number_format($quote->taxSnapshot['rate_bp'] / 100, 2, '.', ''), '0'), '.').'%)' : null,
            'needsProfile' => ! (self::profileForForm($profile)['complete'] ?? false),
            'profile' => self::profileForForm($profile),
            'countries' => Countries::options(),
            'documents' => $documents, 'legalReady' => $documents->isNotEmpty(),
            'requestKey' => (string) Str::uuid(),
            'testCenterUrl' => $this->testCenterUrl($request),
            'hostedSandboxAccounts' => HostedSandboxPolicy::accounts($request->user(), $model),
            'canBuy' => $accountBlock === null,
            'purchaseBlockReason' => $accountBlock === null ? null : __($accountBlock),
        ]);
    }

    public function billingProfile(Request $request): RedirectResponse
    {
        abort_unless(MemberBillingController::visible($request->user()), 404);
        // VAT ids are compared without spaces, dots or dashes, upper case (e.g. "dk 1234-5678" → "DK12345678").
        $request->merge(['vat_id' => ($vat = preg_replace('/[\s.\-]/', '', strtoupper((string) $request->input('vat_id')))) === '' ? null : $vat]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'line1' => ['required', 'string', 'max:120'],
            'line2' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-]*$/'],
            'city' => ['required', 'string', 'max:80'],
            'country' => ['required', 'string', 'size:2', fn ($attribute, $value, $fail) => Countries::valid((string) $value) ? null : $fail(__('Choose a country from the list.'))],
            'vat_id' => ['nullable', 'string', 'regex:/^[A-Z]{2}(?=[A-Z0-9]*\d)[A-Z0-9]{2,13}$/'],
        ], ['vat_id.regex' => __('Enter the VAT number with its country prefix, e.g. DK12345678.')]);
        $profile = BillingProfile::query()->firstOrNew(['user_id' => $request->user()->id]);
        $profile->fill([
            'name' => $data['name'], 'company' => ($data['company'] ?? '') !== '' ? $data['company'] : null, 'country' => strtoupper($data['country']), 'vat_id' => $data['vat_id'] ?? null,
            'address' => ['line1' => $data['line1'], 'line2' => ($data['line2'] ?? '') !== '' ? $data['line2'] : null, 'postal_code' => $data['postal_code'], 'city' => $data['city']],
        ])->save();

        return back()->with('status', __('Billing details saved.'));
    }

    /** The profile as the member's own forms show it (never sent to anyone else). @return array<string, mixed>|null */
    public static function profileForForm(?BillingProfile $profile): ?array
    {
        if ($profile === null) {
            return null;
        }
        $address = $profile->address ?? [];

        return ['name' => $profile->name, 'company' => $profile->company, 'line1' => $address['line1'] ?? '', 'line2' => $address['line2'] ?? '',
            'postal_code' => $address['postal_code'] ?? '', 'city' => $address['city'] ?? '', 'country' => $profile->country, 'vat_id' => $profile->vat_id,
            'complete' => trim((string) $profile->name) !== '' && ($address['line1'] ?? '') !== '' && ($address['postal_code'] ?? '') !== '' && ($address['city'] ?? '') !== ''];
    }

    public function start(Request $request, string $price, CheckoutAbuse $abuse, ProductAvailability $availability): HttpResponse
    {
        if (! $abuse->allow($request->user(), $request->ip())) {
            abort(429, __('Too many attempts. Wait a minute and try again.'));
        }
        [$model, $problem] = $this->sellablePrice($price, $availability);
        if ($problem !== null) {
            return to_route('filament.app.store.index')->with('problem', $problem);
        }
        $currency = $model->currency;
        $data = $request->validate(['accepted' => ['required', 'array', 'max:10'], 'accepted.*' => ['string', 'size:64'], 'request_key' => ['required', 'string', 'max:64'],
            'promotion_code' => ['nullable', 'string', 'max:40'], 'claim_without_payment' => ['sometimes', 'boolean'], 'sandbox_account' => ['nullable', 'string', 'ulid']]);
        $code = trim((string) ($data['promotion_code'] ?? '')) ?: null;
        if ($code !== null && ! self::promotionCheckAllowed($request)) {
            throw ValidationException::withMessages(['promotion_code' => __('Too many attempts. Wait a minute and try again.')]);
        }
        try {
            if (isset($data['sandbox_account'])) {
                if ($data['claim_without_payment'] ?? false) {
                    throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
                }
                $start = $this->checkout->startHostedSandbox($request->user(), $price, $data['sandbox_account'], $data['accepted'], $data['request_key'], $request->ip(), $code);

                return Inertia::location($start->redirectUrl);
            }
            if ($data['claim_without_payment'] ?? false) {
                if (! config('clubarr.commerce_zero_total') || $code === null) {
                    throw new InvalidArgumentException(Promotions::REFUSAL);
                }
                $order = app(ZeroTotalFulfilment::class)->claim($request->user(), $price, $data['accepted'], $data['request_key'], $code, $request->ip());

                return to_route('filament.app.store.return', $order);
            }
            $order = $this->checkout->start($request->user(), $price, 1, $data['accepted'], $data['request_key'], $request->ip(), $currency, $code);
        } catch (InvalidArgumentException $e) {
            // R10: an invalid code gets the same generic message, shown at the code field.
            throw ValidationException::withMessages([$code !== null && $e->getMessage() === Promotions::REFUSAL ? 'promotion_code' : 'checkout' => __($e->getMessage())]);
        }
        $url = $order->gatewayAccount->gateway === 'fake'
            ? route('filament.app.store.fake-pay', $order->checkout_ref)
            : throw new \LogicException('Only the test gateway exists yet.');

        return Inertia::location($url);
    }

    /**
     * The checkout code field: what the code would take off, computed on the server; nothing is reserved
     * (that happens only when the order is created). Every invalid code gets the same message (R10), and
     * checks are limited per member and per IP so codes cannot be guessed.
     */
    public function promotionPreview(Request $request, string $price, ProductAvailability $availability, TaxRates $taxRates): JsonResponse
    {
        $member = $request->user();
        if (! self::promotionCheckAllowed($request)) {
            return response()->json(['message' => __('Too many attempts. Wait a minute and try again.')], 429);
        }
        [$model, $problem] = $this->sellablePrice($price, $availability);
        $code = (string) $request->input('code', '');
        $refusal = response()->json(['message' => __(Promotions::REFUSAL)], 422);
        if ($problem !== null || mb_strlen($code) > 40 || preg_match('/^[A-Z0-9_-]{3,40}$/', PromotionCode::normalise($code)) !== 1) {
            return $refusal;
        }
        $free = false;
        try {
            $promotion = app(Promotions::class)->evaluate($code, $model, 1, $member);
        } catch (InvalidArgumentException) {
            if (! config('clubarr.commerce_zero_total') || CheckoutOrders::accountBlockReason($member) !== null) {
                return $refusal;
            }
            try {
                $promotion = app(Promotions::class)->evaluate($code, $model, 1, $member, zeroTotal: true);
                $free = true;
            } catch (InvalidArgumentException) {
                return $refusal;
            }
        }
        $profile = BillingProfile::query()->where('user_id', $member->id)->first();
        try {
            $quote = $profile === null ? null : PriceQuote::calculate($model, 1, $promotion->discount, $profile->country, now()->toDateString(), $taxRates);
        } catch (InvalidArgumentException) {
            return $refusal;
        }
        if ($free && ($quote === null || $quote->total->minor !== 0)) {
            return $refusal;
        }
        $subtotal = $model->money();

        return response()->json([
            ...($free ? ['claimWithoutPayment' => true] : []), 'code' => $promotion->snapshot['code'], 'discount' => $promotion->discount->decimal(), 'subtotal' => ($quote === null ? $subtotal : $quote->subtotal)->decimal(),
            'tax' => $quote?->tax?->decimal(), 'total' => ($quote === null ? $subtotal->minus($promotion->discount) : $quote->total)->decimal(), 'currency' => $model->currency,
        ]);
    }

    /** R10: one budget for every code check, the preview and a code sent with the payment: 10 a minute per member, 30 per IP. */
    private static function promotionCheckAllowed(Request $request): bool
    {
        foreach (['promo-check:user:'.$request->user()->id => 10, 'promo-check:ip:'.$request->ip() => 30] as $key => $limit) {
            if (! RateLimiter::attempt($key, $limit, fn () => true, 60)) {
                return false;
            }
        }

        return true;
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

    /** The member's own order status for polling; settles a waiting order from a fresh provider fetch. */
    public function status(Request $request, Order $order, SettleCheckout $settle): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $this->settleQuietly($order, $settle);

        return response()->json(OrderStatusView::for($order->fresh()))->header('Cache-Control', 'no-store, private');
    }

    public function return(Request $request, Order $order, SettleCheckout $settle): Response
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $this->settleQuietly($order, $settle);
        $order->refresh();
        $status = $order->status;

        return Inertia::render('StoreReturn', StudioLayout::for($request->user(), 'store') + [
            'status' => $status, 'view' => OrderStatusView::for($order), 'invitations' => $this->deliveredInvitations($order), 'statusUrl' => route('filament.app.store.status', $order), 'order' => $order->public_id, 'product' => (string) ($order->snapshot['product']['name'] ?? ''),
            'total' => $order->totalMoney()->decimal(), 'currency' => $order->currency,
        ]);
    }

    /**
     * Invitations delivered for this order: the buyer's own link, or for a gift only the masked recipient
     * (the gift code goes to the recipient alone).
     *
     * @return list<array{kind: string, link: ?string, recipient: ?string, expiresAt: ?string, claimed: bool, sent: bool}>
     */
    private function deliveredInvitations(Order $order): array
    {
        $items = $order->items()->whereIn('kind', ['invitation', 'gift_invitation'])->get()->keyBy('id');
        if ($items->isEmpty()) {
            return [];
        }

        return Invitation::query()->whereIn('order_item_id', $items->keys())->get()->map(function (Invitation $invitation) use ($items, $order): array {
            $own = $invitation->source === 'paid' && $invitation->bound_user_id === $order->user_id;
            $email = (string) $items[$invitation->order_item_id]->recipient_email;
            [$local, $domain] = array_pad(explode('@', trim($email), 2), 2, '');

            return [
                'kind' => $own ? 'own' : 'gift',
                'link' => $own && ($code = $invitation->code()) !== null ? InvitationMaker::link($code) : null,
                'recipient' => $own || $domain === '' ? null : mb_substr($local, 0, 1).str_repeat('*', max(1, mb_strlen($local) - 1)).'@'.$domain,
                'expiresAt' => $invitation->expires_at?->toIso8601String(), 'claimed' => $invitation->claimed_at !== null,
                'sent' => $own || $invitation->sent_at !== null,
            ];
        })->values()->all();
    }

    private function settleQuietly(Order $order, SettleCheckout $settle): void
    {
        if (! in_array($order->status, ['pending', 'requires_action'], true) || $order->checkout_ref === null) {
            return;
        }
        try {
            $settle->settle($order);
        } catch (Throwable $e) {
            report($e); // the webhook or the expiry run settles it later
        }
    }

    /**
     * The price if it can be bought now, otherwise the reason to show on the store page.
     *
     * @return array{0: ?Price, 1: ?string}
     */
    private function sellablePrice(string $publicId, ProductAvailability $availability): array
    {
        $store = $this->store->check();
        abort_if($store['state'] === 'off', 404);
        if ($store['state'] !== 'open') {
            return [null, __('The store is not open right now.')];
        }
        $price = Price::query()->with('product')->where('public_id', $publicId)->first();
        abort_if($price === null, 404);
        $reasons = $availability->reasons($price->product, $store['currency'], $store['account']);
        if ($reasons !== []) {
            return [null, $reasons[0]['message']];
        }
        if (! $price->active || $price->currency !== $store['currency'] || $availability->sellable(collect([$price]), $store['account'])->isEmpty()) {
            return [null, __('This price is no longer available.')];
        }

        return [$price, null];
    }

    /**
     * @param  Collection<int, Price>  $prices
     * @return array<string, mixed>
     */
    private function card(Product $product, $prices): array
    {
        $rules = $product->eligibility ?? [];
        $limits = array_values(array_filter([
            ($rules['audience'] ?? 'all') === 'new' ? __('New members only') : null,
            ($rules['audience'] ?? 'all') === 'existing' ? __('Existing members only') : null,
            ($rules['groups'] ?? []) !== [] ? __('Selected member groups only') : null,
            isset($rules['max_per_member']) ? __('Up to :n per member', ['n' => $rules['max_per_member']]) : null,
        ]));

        return [
            'id' => $product->public_id, 'kind' => $product->kind, 'kindLabel' => ProductAvailability::kindLabel($product->kind),
            'name' => $product->name, 'description' => $product->description, 'line' => $product->line?->name, 'limits' => $limits,
            'category' => $product->category, 'featured' => $product->featured, 'image' => SiteImage::urlFor($product->image_key),
            'url' => route('filament.app.store.product', $product),
            'prices' => $prices->map(fn (Price $price) => [
                'id' => $price->public_id, 'amount' => $price->money()->decimal(), 'currency' => $price->currency,
                'taxLabel' => match ($price->tax_mode) {
                    'inclusive' => __('incl. tax'), 'exclusive' => __('plus tax'), default => __('no tax')
                },
                'term' => $product->kind === 'credits' ? __(':n request credits', ['n' => (int) $product->credits])
                    : ($price->access_days ? __(':n days of access', ['n' => $price->access_days]) : __('One-time payment')),
            ])->values()->all(),
        ];
    }

    private function fakeOrder(Request $request, string $ref): Order
    {
        abort_unless(in_array('fake', app(GatewayRegistry::class)->available(), true), 404);
        $order = Order::query()->where('checkout_ref', $ref)->where('user_id', $request->user()->id)->first();
        abort_if($order === null || $order->gatewayAccount?->gateway !== 'fake', 404);

        return $order;
    }
}
