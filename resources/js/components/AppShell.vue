<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import AdminLayout from './admin/AdminLayout.vue';
import MemberLayout from './member/MemberLayout.vue';
import { shouldRefreshBadges } from '../support/polling.js';

const props = defineProps({ title: String, site: Object, viewer: Object, urls: Object, current: String, area: String });
const admin = computed(() => props.area ? props.area === 'admin' : !['home', 'access', 'find', 'requests', 'stats', 'wishes', 'club', 'help', 'devices', 'invite', 'account', 'my-security', 'store', 'billing'].includes(props.current));
const page = usePage();
const badges = ref(page.props.navigationBadges ?? {});
provide('navigationBadges', badges);
let polling;
let pending;
let lastStarted = -Infinity;
watch(() => page.props.navigationBadges, value => {
    pending?.abort();
    badges.value = value ?? {};
});
async function refreshBadges() {
    const now = performance.now();
    if (!shouldRefreshBadges({ now, lastStarted, hidden: document.hidden, pending: !!pending, hasUrl: !!props.urls.navigationUpdates })) return;
    const request = new AbortController();
    pending = request;
    lastStarted = now;
    const timeout = setTimeout(() => request.abort(), 15000);
    try {
        const response = await fetch(props.urls.navigationUpdates, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok || response.redirected) return;
        const values = await response.json();
        if (!request.signal.aborted) badges.value = values;
    } catch {
        // Keep the last counts while temporarily offline.
    } finally {
        clearTimeout(timeout);
        if (pending === request) pending = null;
    }
}
onMounted(() => {
    polling = setInterval(refreshBadges, 30000);
    document.addEventListener('visibilitychange', refreshBadges);
    window.addEventListener('focus', refreshBadges);
});
onUnmounted(() => {
    clearInterval(polling);
    pending?.abort();
    document.removeEventListener('visibilitychange', refreshBadges);
    window.removeEventListener('focus', refreshBadges);
});
</script>

<template>
    <AdminLayout v-if="admin" :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current"><slot /></AdminLayout>
    <MemberLayout v-else :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current" :badges="badges"><slot /></MemberLayout>
</template>

