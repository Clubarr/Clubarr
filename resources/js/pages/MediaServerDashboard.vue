<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, RefreshCw } from '../../theme/icons.js';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import ServerDashboardContent from '../components/admin/ServerDashboardContent.vue';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, server: Object, libraries: Array, capabilities: Array, health: Object, activity: Object, links: Object });
const busy = ref(false);
function refresh() {
    router.reload({ only: ['server', 'libraries', 'capabilities', 'health', 'activity', 'links'], onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
}
</script>

<template>
    <AppShell :title="server.name" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto ms-dashboard-page">
            <Link :href="urls.servers" class="text-link"><ArrowLeft data-icon-role="action" aria-hidden="true" /> Media servers</Link>
            <PageHeader eyebrow="Server dashboard" :title="server.name" :description="server.provider + ' · Stored observations and server management'">
                <button class="cx-btn" type="button" :disabled="busy" @click="refresh"><RefreshCw data-icon-role="action" aria-hidden="true" /> Refresh dashboard</button>
                <Link :href="links.settings" class="cx-btn is-primary">Connection settings</Link>
            </PageHeader>
            <ServerDashboardContent :server="server" :libraries="libraries" :capabilities="capabilities" :health="health" :activity="activity" :links="links" />
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/MediaServerDashboard.css"></style>
