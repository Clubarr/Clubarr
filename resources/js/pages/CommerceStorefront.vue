<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ExternalLink, Package, ShoppingBag, Ticket } from 'lucide-vue-next';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Stat from '../components/admin/Stat.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, state: String, requestedOpen: Boolean,
    reasons: Array, currency: String, paymentMode: String, counts: Object, checks: Object,
    settingsUrl: String, productsUrl: String, storeUrl: String, testCenterUrl: String,
});
const states = {
    off: ['off', 'Off'], closed: ['off', 'Closed'], unconfigured: ['warn', 'Needs setup'], open: ['ok', 'Open for checkout'],
};
const stateInfo = computed(() => states[props.state] ?? states.off);
const items = computed(() => [
    { key: 'commerce', label: t('Commerce enabled'), detail: t('Turn Commerce on before opening the store.') },
    { key: 'currency', label: t('Shop currency'), detail: props.currency || t('Choose a currency.') },
    { key: 'gateway', label: t('Payment gateway'), detail: t('An enabled gateway must accept the shop currency.') },
    { key: 'legal', label: t('Legal pages'), detail: t('Choose published terms, refund and privacy pages.') },
    { key: 'products', label: t('Checkout-ready products'), detail: t('At least one visible product needs a supported price.') },
    { key: 'delivery', label: t('Complete delivery capability'), detail: t('Full product delivery is not implemented yet.') },
]);
</script>

<template>
    <AppShell :title="t('Storefront')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Storefront')" :description="t('Manage storefront readiness and understand what members can access.')">
            <Link v-if="testCenterUrl" :href="testCenterUrl" class="cx-btn">{{ t('Test Center') }}</Link>
            <Link v-if="settingsUrl" :href="settingsUrl" class="cx-btn">{{ t('Commerce settings') }}</Link>
            <Link v-if="storeUrl" :href="storeUrl" class="cx-btn is-primary"><ExternalLink :size="16" aria-hidden="true" />{{ t('View current storefront') }}</Link>
        </PageHeader>

        <Panel :title="t('Store status')">
            <template #actions><StatusBadge :status="stateInfo[0]" :label="t(stateInfo[1])" /></template>
            <div class="storefront-meta">
                <div><small>{{ t('Storefront setting') }}</small><strong>{{ requestedOpen ? t('Open') : t('Closed') }}</strong></div>
                <div><small>{{ t('Payment mode') }}</small><strong>{{ paymentMode === 'sandbox' ? t('Sandbox') : (paymentMode || t('Not configured')) }}</strong></div>
                <div><small>{{ t('Member navigation') }}</small><strong>{{ state === 'open' ? t('Shown automatically') : t('Hidden') }}</strong></div>
            </div>
            <p v-for="reason in reasons" :key="reason.code" class="cx-hint">{{ reason.message }}</p>
            <p class="cx-hint">{{ t('Opening and closing the store is currently managed under Products. Existing orders remain available.') }}</p>
            <Link v-if="productsUrl" :href="productsUrl" class="cx-btn">{{ t('Manage products') }}</Link>
        </Panel>

        <div class="storefront-stats">
            <Stat :icon="Package" :label="t('Visible products')" :value="counts.visible" :href="productsUrl || undefined" />
            <Stat :icon="ShoppingBag" :label="t('Checkout-ready products')" :value="counts.checkoutReady" :detail="t('Valid price and gateway; not a delivery guarantee.')" />
            <Stat :icon="ShoppingBag" :label="t('Products passing sale policy')" :value="counts.saleReady" :detail="t('Delivery gate passed; individual eligibility and store status still apply.')" />
            <Stat :icon="Ticket" :label="t('Conditional sandbox delivery')" :value="counts.conditionalDelivery" :detail="t('Access extensions for eligible existing test members only.')" />
        </div>

        <Panel :title="t('Setup checklist')" :description="t('Resolve configuration issues before inviting members to the shop.')">
            <ul class="storefront-checklist">
                <li v-for="item in items" :key="item.key">
                    <div class="storefront-check-text">
                        <StatusBadge :status="checks[item.key].ready ? 'ok' : 'warn'" :label="checks[item.key].ready ? t('Ready') : t('Needs attention')" />
                        <strong>{{ item.label }}</strong>
                        <small class="cx-hint">{{ item.detail }}</small>
                    </div>
                    <Link v-if="checks[item.key].url" :href="checks[item.key].url" class="cx-btn">{{ t('Configure') }}</Link>
                </li>
            </ul>
        </Panel>
    </AppShell>
</template>

<style scoped>
.storefront-meta, .storefront-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; }
.storefront-meta > div, .storefront-check-text { display: flex; flex-direction: column; align-items: flex-start; gap: .25rem; min-width: 0; }
.storefront-meta small { opacity: .75; }
.storefront-checklist { list-style: none; padding: 0; margin: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: .75rem; }
.storefront-checklist li { border: 1px solid var(--cx-line); border-radius: .6rem; padding: .85rem; display: flex; align-items: center; justify-content: space-between; gap: .75rem; min-width: 0; }
.storefront-checklist .cx-btn { flex: 0 0 auto; }
@media (max-width: 450px) { .storefront-checklist li { flex-wrap: wrap; } }
</style>
