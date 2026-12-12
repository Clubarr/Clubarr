import { ChartColumn, FileText, Inbox, ListChecks, Package, Plug, Repeat, Settings, Store, Ticket, Webhook } from 'lucide-vue-next';

export function commerceGroups(nav) {
    return [
        { group: 'Commerce', label: 'Catalogue', items: [
            { key: 'commerce-storefront', label: 'Storefront', icon: Store, url: nav['commerce-storefront'] },
            { key: 'commerce-products', label: 'Products', icon: Package, url: nav['commerce-products'] },
            { key: 'commerce-promotions', label: 'Promotions', icon: Ticket, url: nav['commerce-promotions'] },
            { key: 'commerce-capacity', label: 'Capacity', icon: Package, url: nav['commerce-capacity'] },
        ] },
        { group: 'Commerce billing', label: 'Commerce billing', items: [
            { key: 'commerce-orders', label: 'Orders', icon: Inbox, url: nav['commerce-orders'] },
            { key: 'commerce-subscriptions', label: 'Subscriptions', icon: Repeat, url: nav['commerce-subscriptions'] },
            { key: 'commerce-documents-list', label: 'Documents', icon: FileText, url: nav['commerce-documents-list'] },
            { key: 'commerce-reports', label: 'Reports', icon: ChartColumn, url: nav['commerce-reports'] },
            { key: 'commerce-reconciliation', label: 'Review queue', icon: ListChecks, url: nav['commerce-reconciliation'] },
        ] },
        { group: 'Commerce setup', label: 'Commerce setup', items: [
            { key: 'commerce-settings', label: 'General settings', icon: Settings, url: nav['commerce-settings'] },
            { key: 'commerce-gateways', label: 'Payment gateways', icon: Plug, url: nav['commerce-gateways'] },
            { key: 'commerce-tax', label: 'Tax settings', icon: FileText, url: nav['commerce-tax'] },
            { key: 'commerce-legal', label: 'Legal pages', icon: FileText, url: nav['commerce-legal'] },
            { key: 'commerce-documents', label: 'Seller & documents', icon: FileText, url: nav['commerce-documents'] },
            { key: 'commerce-test-center', label: 'Test Center', icon: ListChecks, url: nav['commerce-test-center'] },
            { key: 'commerce-webhooks', label: 'Webhook inbox', icon: Webhook, url: nav['commerce-webhooks'] },
        ] },
    ];
}
