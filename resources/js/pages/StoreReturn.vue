<script setup>
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import { pollDelays, shouldPoll } from '../support/orderStatus.js';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, status: String, view: Object, statusUrl: String, invitations: { type: Array, default: () => [] }, order: String, product: String, total: String, currency: String });
const view = ref(props.view);
const gaveUp = ref(false);
const checking = ref(false);
const delays = pollDelays();
let attempt = 0;
let timer = null;
let stopped = false;

async function check() {
    checking.value = true;
    try {
        const response = await fetch(props.statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (response.ok) view.value = await response.json();
    } catch {
        // offline or server busy: the next attempt tries again
    } finally {
        checking.value = false;
    }
}
function schedule() {
    if (stopped) return;
    if (!shouldPoll(view.value, attempt)) { gaveUp.value = !view.value?.terminal; return; }
    timer = setTimeout(async () => { await check(); attempt++; schedule(); }, delays[attempt]);
}
function copy(text) { navigator.clipboard?.writeText(text); }
async function refreshNow() { gaveUp.value = false; attempt = 0; await check(); schedule(); }
onMounted(schedule);
onBeforeUnmount(() => { stopped = true; clearTimeout(timer); });
</script>

<template>
    <AppShell :title="t('Order')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text"><h1>{{ product }}</h1><p>{{ t('Order') }} <code>{{ order }}</code></p></div>
        </header>
        <div aria-live="polite">
            <MxNotice :tone="view.tone" :title="view.label" role="status">{{ view.detail }}</MxNotice>
        </div>
        <p v-if="!view.terminal && !gaveUp" class="mx-hint">{{ checking ? t('Checking…') : t('This page updates by itself.') }}</p>
        <p v-if="gaveUp" class="mx-hint">{{ t('This is taking longer than usual.') }} <button type="button" class="mx-btn mx-btn-small" @click="refreshNow">{{ t('Check again') }}</button></p>
        <MxSection v-if="invitations.length" :title="t('Invitations')">
            <ul class="mx-facts">
                <li v-for="(inv, i) in invitations" :key="i">
                    <template v-if="inv.kind === 'own'">
                        <strong>{{ t('Your invitation') }}</strong>
                        <template v-if="inv.claimed"> · {{ t('Used') }}</template>
                        <template v-else-if="inv.link"> · <a :href="inv.link">{{ t('Use it now') }}</a> <button type="button" class="mx-btn mx-btn-small" @click="copy(inv.link)">{{ t('Copy link') }}</button></template>
                    </template>
                    <template v-else>
                        <strong>{{ t('Gift') }}</strong> · {{ inv.claimed ? t('Claimed by the recipient') : (inv.sent ? t('Sent to :email', { email: inv.recipient }) : t('Being sent to :email', { email: inv.recipient })) }}
                    </template>
                    <span v-if="inv.expiresAt && !inv.claimed" class="mx-hint"> · {{ t('Valid until :date', { date: new Date(inv.expiresAt).toLocaleDateString() }) }}</span>
                </li>
            </ul>
        </MxSection>
        <MxSection :title="t('Total')"><p><strong>{{ total }} {{ currency }}</strong></p></MxSection>
        <div class="mx-head-actions">
            <Link v-if="urls.billing" class="mx-btn" :href="urls.billing">{{ t('All orders') }}</Link>
            <Link v-if="urls.store" class="mx-btn" :href="urls.store">{{ t('Back to the store') }}</Link>
        </div>
    </AppShell>
</template>
