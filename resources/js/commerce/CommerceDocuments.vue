<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { t } from '../support/i18n.js';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Notice from '../components/admin/Notice.vue';
import ReauthDialog from '../components/admin/ReauthDialog.vue';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, documents: Object, canHold: Boolean, canReveal: Boolean, usesTwoFactor: Boolean });
const pending = ref(null);
const revealing = ref(null);
// The full receipt (buyer details) needs a fresh confirmation; it then opens in a new tab.
const revealed = () => { const d = revealing.value; revealing.value = null; window.open(`${d.url}?full=1`, '_blank', 'noopener'); };
const date = iso => (iso ? new Date(iso).toLocaleDateString() : '—');
const confirmed = () => { const d = pending.value; pending.value = null; router.post(`/admin/commerce/documents/${d.id}/legal-hold`, { hold: !d.legalHold }, { preserveScroll: true }); };
</script>

<template>
    <AppShell title="Documents" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="Commerce" :title="t('Documents')" :description="t('Receipts issued for paid orders and subscription periods. Issued documents never change; every opened document is logged.')" />
        <Notice />
        <Panel :title="t('Issued documents')">
            <p v-if="!documents.data.length" class="cx-hint">{{ t('No documents yet. Receipts are issued once a seller profile exists and an order is paid.') }}</p>
            <div v-else class="cx-table-wrap">
                <table class="cx-table">
                    <thead><tr><th>{{ t('Number') }}</th><th>{{ t('Issued') }}</th><th>{{ t('Member') }}</th><th>{{ t('Total') }}</th><th>{{ t('Kept until') }}</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="d in documents.data" :key="d.id">
                            <td><code>{{ d.number }}</code><div class="cx-hint">{{ t('Receipt') }}</div>
                                <div v-for="n in d.creditNotes" :key="n.id" class="cx-hint"><a :href="n.url" target="_blank" rel="noopener">{{ t('Credit note') }} {{ n.number }}</a> · −{{ n.gross }} {{ d.currency }}</div></td>
                            <td>{{ date(d.issuedAt) }}</td>
                            <td>{{ d.member }}</td>
                            <td>{{ d.gross }} {{ d.currency }}</td>
                            <td>{{ d.retentionUntil }}<div v-if="d.legalHold" class="cx-badge">{{ t('Legal hold') }}</div></td>
                            <td class="dl-actions"><a class="cx-btn" :href="d.url" target="_blank" rel="noopener">{{ t('Open') }}</a><a class="cx-btn" :href="d.pdf">PDF</a>
                                <button v-if="canReveal" type="button" class="cx-btn" @click="revealing = d">{{ t('Open with billing details') }}</button>
                                <button v-if="canHold" type="button" class="cx-btn" @click="pending = d">{{ d.legalHold ? t('Release hold') : t('Legal hold') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="documents.last_page > 1" class="cx-actions" :aria-label="t('Document pages')">
                <Link v-if="documents.prev_page_url" class="cx-btn" :href="documents.prev_page_url">{{ t('Previous') }}</Link>
                <span>{{ documents.current_page }} / {{ documents.last_page }}</span>
                <Link v-if="documents.next_page_url" class="cx-btn" :href="documents.next_page_url">{{ t('Next') }}</Link>
            </nav>
        </Panel>
        <ReauthDialog :open="revealing !== null" url="/admin/reauthenticate" :two-factor="usesTwoFactor" @confirmed="revealed" @close="revealing = null" />
        <ReauthDialog :open="pending !== null" url="/admin/reauthenticate" :two-factor="usesTwoFactor" @confirmed="confirmed" @close="pending = null" />
    </AppShell>
</template>

<style scoped>
.dl-actions { display: flex; flex-wrap: wrap; gap: .4rem; }
</style>
