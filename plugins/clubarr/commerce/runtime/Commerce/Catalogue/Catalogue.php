<?php

namespace App\Commerce\Catalogue;

use App\Commerce\CommerceMode;
use App\Services\SiteSettings;

/** The catalogue engine's interface for other engines (orders, checkout, storefront). */
final class Catalogue
{
    public function __construct(private readonly CommerceMode $mode, private readonly SiteSettings $settings) {}

    /** The shop currency cannot change once any price exists (every order references a price). */
    public function currencyLocked(): bool
    {
        return Price::query()->exists();
    }

    /** An active price of an active, unarchived product in the shop currency, while purchases are allowed. */
    public function purchasablePrice(string $publicId): ?Price
    {
        if (! $this->mode->purchasesAllowed()) {
            return null;
        }

        return Price::query()->with('product')->where('public_id', $publicId)->where('active', true)
            ->where('currency', (string) $this->settings->get('commerce_currency'))
            ->whereHas('product', fn ($q) => $q->where('active', true)->whereNull('archived_at'))
            ->first();
    }
}
