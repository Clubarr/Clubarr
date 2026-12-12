<?php

namespace App\Commerce;

use App\Support\Permission;

final class CommerceAdmin
{
    public const LINKS = [
        'commerce-settings' => 'commerce.settings',
        'commerce-gateways' => 'commerce.settings.gateways',
        'commerce-promotions' => 'commerce.promotions',
        'commerce-test-center' => 'commerce.settings.test-center',
        'commerce-storefront' => 'commerce.storefront.show',
        'commerce-products' => 'commerce.products',
        'commerce-reconciliation' => 'commerce.reconciliation',
        'commerce-webhooks' => 'commerce.webhooks',
        'commerce-orders' => 'commerce.orders',
        'commerce-reports' => 'commerce.reports',
        'commerce-documents-list' => 'commerce.documents',
        'commerce-subscriptions' => 'commerce.subscriptions',
        'commerce-tax' => 'commerce.settings.tax',
        'commerce-legal' => 'commerce.settings.legal',
        'commerce-documents' => 'commerce.settings.documents',
        'commerce-capacity' => 'commerce.capacity',
    ];

    public const PERMISSIONS = [
        'commerce.settings' => Permission::COMMERCE_GATEWAYS,
        'commerce.settings.*' => Permission::COMMERCE_GATEWAYS,
        'commerce.products' => Permission::COMMERCE_VIEW,
        'commerce.promotions' => Permission::COMMERCE_VIEW,
        'commerce.promotions.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.orders' => Permission::COMMERCE_VIEW,
        'commerce.documents' => Permission::COMMERCE_VIEW,
        'commerce.reports' => Permission::COMMERCE_REPORTS,
        'commerce.reports.export' => Permission::COMMERCE_EXPORT,
        'commerce.documents.show' => Permission::COMMERCE_VIEW,
        'commerce.documents.pdf' => Permission::COMMERCE_VIEW,
        'commerce.documents.credit-note' => Permission::COMMERCE_VIEW,
        'commerce.documents.legal-hold' => Permission::COMMERCE_LEGAL_HOLD,
        'commerce.subscriptions' => Permission::COMMERCE_VIEW,
        'commerce.subscriptions.show' => Permission::COMMERCE_VIEW,
        'commerce.subscriptions.*' => Permission::COMMERCE_SUBSCRIPTIONS,
        'commerce.orders.billing' => Permission::COMMERCE_SENSITIVE,
        'commerce.orders.refund' => Permission::COMMERCE_REFUNDS,
        'commerce.capacity' => Permission::COMMERCE_CAPACITY,
        'commerce.capacity.*' => Permission::COMMERCE_CAPACITY,
        'commerce.products.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.product-lines.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.prices.*' => Permission::COMMERCE_CATALOGUE,
        'commerce.storefront' => Permission::COMMERCE_CATALOGUE,
        'commerce.reconciliation' => Permission::COMMERCE_VIEW,
        'commerce.webhooks' => Permission::COMMERCE_GATEWAYS,
        'commerce.webhooks.*' => Permission::COMMERCE_GATEWAYS,
        'commerce.reconciliation.*' => Permission::COMMERCE_REFUNDS,
        'commerce.storefront.show' => Permission::COMMERCE_VIEW,
        'commerce.gateways.*' => Permission::COMMERCE_GATEWAYS,
    ];

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            Permission::COMMERCE_VIEW => __('See commerce overview, orders, subscriptions and documents (personal data masked)'),
            Permission::COMMERCE_REPORTS => __('Financial reports (totals only)'),
            Permission::COMMERCE_SENSITIVE => __('See unmasked billing details (every view is audited)'),
            Permission::COMMERCE_EXPORT => __('Export financial data'),
            Permission::COMMERCE_LEGAL_HOLD => __('Place or release legal holds'),
            Permission::COMMERCE_CATALOGUE => __('Products, prices, promotions and the storefront'),
            Permission::COMMERCE_SUBSCRIPTIONS => __('Change and cancel subscriptions'),
            Permission::COMMERCE_REFUNDS => __('Refunds, credit notes and disputes'),
            Permission::COMMERCE_MANUAL_PAYMENTS => __('Record manual payments'),
            Permission::COMMERCE_CAPACITY => __('Capacity limits'),
            Permission::COMMERCE_GATEWAYS => __('Payment gateways, currency, tax, seller details and turning Commerce on or off'),
        ];
    }
}
