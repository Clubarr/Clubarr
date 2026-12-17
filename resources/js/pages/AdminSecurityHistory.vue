<script setup>
import { Link, router } from '@inertiajs/vue3';
import { History } from '../../theme/icons.js';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import SecurityNav from '../components/admin/SecurityNav.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { dateTime } from '../support/format.js';
import { t } from '../support/i18n.js';
import { ACTION_LABEL, ACTION_STATUS } from '../support/security.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, filters: Object, actions: Object });
function filter(extra) {
    const next = { ...props.filters, ...extra };
    router.get(props.urls.securityHistory, Object.fromEntries(Object.entries(next).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AppShell :title="t('Enforcement history')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Security')" :title="t('Enforcement history')" :description="t('Every step Clubarr took or would have taken. In monitor mode and dry runs nothing is changed.')" />
            <SecurityNav :urls="urls" active="history" />
            <Notice />
            <Panel :title="t('Actions')" :icon="History" flush>
                <template #actions>
                    <form class="cx-filters" role="search" @submit.prevent>
                        <select :value="filters.action ?? ''" :aria-label="t('Action')" @change="filter({ action: $event.target.value || undefined })">
                            <option value="">{{ t('All actions') }}</option>
                            <option v-for="(label, key) in ACTION_LABEL" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                        <select :value="filters.status ?? ''" :aria-label="t('Status')" @change="filter({ status: $event.target.value || undefined })">
                            <option value="">{{ t('All statuses') }}</option>
                            <option v-for="(s, key) in ACTION_STATUS" :key="key" :value="key">{{ t(s[1]) }}</option>
                        </select>
                    </form>
                </template>
                <div v-if="actions.data.length" class="cx-table-wrap">
                    <table>
                        <thead><tr><th scope="col">{{ t('When') }}</th><th scope="col">{{ t('Member') }}</th><th scope="col">{{ t('Action') }}</th><th scope="col">{{ t('Status') }}</th><th scope="col">{{ t('Reason') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="a in actions.data" :key="a.id">
                                <td>{{ dateTime(a.at) }}</td>
                                <td>{{ a.member?.name ?? t('Not available') }}</td>
                                <td>{{ t(ACTION_LABEL[a.action] ?? a.action) }}<small v-if="a.until" class="security-history-time">{{ t('Until :time', { time: dateTime(a.until) }) }}</small></td>
                                <td>
                                    <StatusBadge :status="ACTION_STATUS[a.status]?.[0] ?? 'off'" :label="t(ACTION_STATUS[a.status]?.[1] ?? a.status)" />
                                    <small v-if="a.reverted" class="security-history-time">{{ t('Reverted :time', { time: dateTime(a.reverted) }) }}</small>
                                </td>
                                <td>{{ a.reason }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="History" :title="t('Nothing here yet')" />
                <template v-if="actions.last_page > 1" #footer>
                    <nav class="cx-actions" :aria-label="t('History pages')">
                        <Link v-if="actions.prev_page_url" class="cx-btn" :href="actions.prev_page_url" preserve-scroll>{{ t('Previous') }}</Link>
                        <span>{{ t('Page :page of :last', { page: actions.current_page, last: actions.last_page }) }}</span>
                        <Link v-if="actions.next_page_url" class="cx-btn" :href="actions.next_page_url" preserve-scroll>{{ t('Next') }}</Link>
                    </nav>
                </template>
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminSecurityHistory.css"></style>
