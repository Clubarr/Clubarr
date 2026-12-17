<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Download, Eye, LogOut, MonitorSmartphone, ShieldAlert, Trash2 } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import SecurityNav from '../components/admin/SecurityNav.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { dateTime, relative } from '../support/format.js';
import { t } from '../support/i18n.js';
import { ACTION_LABEL, ACTION_STATUS, ENFORCEMENT, EVENT_STATUS, MODE, SEVERITY, SIGNAL_NOTE } from '../support/security.js';
import { filterDevices, riskObservation } from '../support/securityV2.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, member: Object, rules: Object, risk: Object, riskObservedAt: String, devices: Array, browsers: Array, sessions: Array, streams: Array, events: Array, actions: Array, revealed: Boolean, memberUrls: Object, geo: Boolean });
const post = (url, data = {}) => router.post(url, data, { preserveScroll: true });
const deviceSearch = ref('');
const deviceStatus = ref('');
const visibleDevices = computed(() => filterDevices(props.devices, deviceSearch.value, deviceStatus.value));
const pendingChange = ref(null);
const changeBusy = ref(false);
function askChange(url, title, detail, data = {}) {
    if (changeBusy.value) return;
    pendingChange.value = { url, title, detail, data };
}
function applyChange() {
    if (!pendingChange.value || changeBusy.value) return;
    const action = pendingChange.value;
    router.post(action.url, action.data, { preserveScroll: true, onStart: () => { changeBusy.value = true; },
        onSuccess: () => { pendingChange.value = null; }, onFinish: () => { changeBusy.value = false; } });
}
const device = (d, op) => askChange(props.memberUrls.device.replace('__id__', d.id).replace('__op__', op),
    t('Confirm device change'), [d.name, d.server].filter(Boolean).join(' · '));
const value = v => (Array.isArray(v) ? v.join(', ') : typeof v === 'object' && v !== null ? JSON.stringify(v) : typeof v === 'boolean' ? (v ? t('Allowed') : t('Forbidden')) : v);

const sanction = useForm({ action: 'suspend', hours: 24, reason: '' });
const confirming = ref(null);
const doSanction = () => sanction.post(props.memberUrls.sanction, { preserveScroll: true, onSuccess: () => { confirming.value = null; } });
</script>

<template>
    <AppShell :title="member.name" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Security')" :title="member.name" :description="member.email">
                <a v-if="memberUrls.admin" class="cx-btn" :href="memberUrls.admin">{{ t('Member page') }}</a>
            </PageHeader>
            <SecurityNav :urls="urls" />
            <Notice />
            <div class="cx-chips">
                <StatusBadge :status="member.disabled ? 'fail' : 'ok'" :label="member.disabled ? t('Disabled') : t('Active')" />
                <span v-if="member.membership" class="cx-chip">{{ member.membership }}</span>
                <span v-for="g in member.groups" :key="g" class="cx-chip">{{ g }}</span>
            </div>
            <p v-if="!revealed" class="cx-hint">{{ t('IP addresses are masked.') }} <Link :href="memberUrls.reveal">{{ t('Show full IP addresses (this is logged)') }}</Link></p>
            <p v-else class="cx-hint">{{ t('Full IP addresses are shown. This was logged.') }}</p>

            <Panel :title="t('Risk')" :description="t(SIGNAL_NOTE)" :icon="ShieldAlert">
                <p class="cx-hint">{{ riskObservedAt ? t('Risk calculated at :time', { time: dateTime(riskObservedAt) }) : t('No recorded risk observation') }}</p>
                <p v-if="riskObservation(riskObservedAt, Date.now()) === 'stale'" class="cx-hint">{{ t('Risk observation is older than two hours.') }}</p>
                <p v-if="risk && riskObservedAt"><StatusBadge :status="risk.score >= 85 ? 'fail' : risk.score >= 60 ? 'warn' : 'info'" :label="t('Risk :score of 100', { score: risk.score })" /></p>
                <ul v-if="risk?.signals?.length" class="cx-list">
                    <li v-for="s in risk.signals" :key="s.key"><div class="cx-list-main"><strong>{{ s.label }} (+{{ s.points }})</strong><small>{{ s.why }}</small></div></li>
                </ul>
                <p v-else>{{ t('No signals.') }}</p>
            </Panel>

            <Panel :title="t('Rules that apply')" :description="t('The most specific policy wins for each rule. Server types differ in what can be enforced.')" :icon="ShieldAlert" flush>
                <div v-if="rules.all.length || rules.servers.some(s => s.rules.length)" class="cx-table-wrap">
                    <table>
                        <thead><tr><th scope="col">{{ t('Rule') }}</th><th scope="col">{{ t('Value') }}</th><th scope="col">{{ t('Set by policy') }}</th><th scope="col">{{ t('Mode') }}</th></tr></thead>
                        <tbody>
                            <template v-for="group in [{ name: t('All servers'), rules: rules.all }, ...rules.servers.map(s => ({ name: `${s.name} (${s.type})`, rules: s.rules }))]" :key="group.name">
                                <tr v-if="group.rules.length"><th scope="rowgroup" colspan="4">{{ group.name }}</th></tr>
                                <tr v-for="r in group.rules" :key="group.name + r.rule">
                                    <td>{{ r.label }}</td><td>{{ value(r.value) }}</td><td>{{ r.policy }} ({{ r.scope }})</td>
                                    <td><StatusBadge :status="MODE[r.mode]?.[0] ?? 'off'" :label="t(MODE[r.mode]?.[1] ?? r.mode)" /><StatusBadge v-if="r.dryRun" status="info" :label="t('Dry run')" /></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="ShieldAlert" :title="t('No policy applies to this member')" />
            </Panel>

            <Panel :title="t('Recent playback observations')" :description="t('Recorded playback is not a continuous live check.')" :icon="MonitorSmartphone" flush>
                <div v-if="streams.length" class="cx-table-wrap">
                    <table>
                        <thead><tr><th scope="col">{{ t('Title') }}</th><th scope="col">{{ t('Server') }}</th><th scope="col">{{ t('Device') }}</th><th scope="col">{{ t('IP address') }}</th><th scope="col">{{ t('Country') }}</th><th scope="col">{{ t('Status') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="s in streams" :key="s.id">
                                <td>{{ s.title }}</td><td>{{ s.server }}</td><td>{{ [s.device, s.client].filter(Boolean).join(' · ') }}</td>
                                <td class="cx-mono">{{ s.ip ?? t('Not available') }}<small v-if="s.local"> ({{ t('local network') }})</small></td>
                                <td>{{ s.country ?? t('Not available') }}</td>
                                <td><StatusBadge :status="s.live ? 'ok' : 'off'" :label="s.live ? t('Live') : t('Ended')" /><small class="security-member-meta">{{ relative(s.started) }}</small></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="MonitorSmartphone" :title="t('Nothing playing')" />
            </Panel>

            <Panel :title="t('Media devices')" :description="t('Filter the returned device history.')" :icon="MonitorSmartphone" flush>
                <template #actions><form class="cx-filters" role="search" @submit.prevent><input v-model="deviceSearch" type="search" maxlength="100" :aria-label="t('Search devices')" :placeholder="t('Search devices')"><select v-model="deviceStatus" :aria-label="t('Status')"><option value="">{{ t('All statuses') }}</option><option value="trusted">{{ t('Trusted') }}</option><option value="blocked">{{ t('Blocked') }}</option><option value="untrusted">{{ t('Not trusted') }}</option></select></form></template>
                <div v-if="visibleDevices.length" class="cx-table-wrap">
                    <table>
                        <thead><tr><th scope="col">{{ t('Device') }}</th><th scope="col">{{ t('Server') }}</th><th scope="col">{{ t('IP address') }}</th><th scope="col">{{ t('Country') }}</th><th scope="col">{{ t('Last seen') }}</th><th scope="col">{{ t('Status') }}</th><th scope="col">{{ t('Actions') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="d in visibleDevices" :key="d.id">
                                <td>{{ d.name }}<small class="security-member-meta">{{ [d.client, d.platform].filter(Boolean).join(' · ') }}</small></td>
                                <td>{{ d.server }}</td><td class="cx-mono">{{ d.ip ?? t('Not available') }}</td><td>{{ d.country ?? t('Not available') }}</td>
                                <td>{{ dateTime(d.last) }}<small class="security-member-meta">{{ t('First seen :time', { time: relative(d.first) }) }}</small></td>
                                <td><StatusBadge v-if="d.blocked" status="fail" :label="t('Blocked')" /><StatusBadge v-else-if="d.trusted" status="ok" :label="t('Trusted')" /><StatusBadge v-else status="off" :label="t('Not trusted')" /></td>
                                <td class="cx-actions">
                                    <button type="button" class="cx-btn is-sm" @click="device(d, d.trusted ? 'untrust' : 'trust')">{{ d.trusted ? t('Stop trusting') : t('Trust') }}<span class="sr-only"> {{ d.name }}</span></button>
                                    <button type="button" class="cx-btn is-sm" @click="device(d, d.blocked ? 'unblock' : 'block')">{{ d.blocked ? t('Unblock') : t('Block') }}<span class="sr-only"> {{ d.name }}</span></button>
                                    <button type="button" class="cx-btn is-sm is-danger" @click="device(d, 'forget')">{{ t('Forget') }}<span class="sr-only"> {{ d.name }}</span></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="MonitorSmartphone" :title="devices.length ? t('No matching devices') : t('No devices seen yet')" />
            </Panel>

            <Panel :title="t('Signed-in browsers')" :icon="LogOut" flush>
                <template #actions>
                    <button type="button" class="cx-btn is-sm" @click="askChange(memberUrls.signOut, t('Sign out everywhere'), member.name)"><LogOut data-icon-role="hint" aria-hidden="true" /> {{ t('Sign out everywhere') }}</button>
                </template>
                <ul v-if="sessions.length" class="cx-list">
                    <li v-for="s in sessions" :key="s.id" class="security-member-session">
                        <div class="cx-list-main"><span class="cx-mono">{{ s.ip ?? t('Not available') }}</span><small>{{ s.agent }}</small><small>{{ t('Last active :time', { time: relative(s.last) }) }}</small></div>
                        <StatusBadge v-if="s.current" status="info" :label="t('Your session')" />
                        <button v-else type="button" class="cx-btn is-sm" @click="askChange(memberUrls.session, t('End session'), s.agent, { id: s.id })">{{ t('End session') }}</button>
                    </li>
                </ul>
                <EmptyState v-else :icon="LogOut" :title="t('No signed-in browsers')" />
                <p v-if="browsers.length" class="cx-hint security-member-browsers">{{ t('Remembered browsers: :list', { list: browsers.map(b => b.name).join(', ') }) }}</p>
            </Panel>

            <Panel :title="t('Events')" :icon="ShieldAlert" flush>
                <ul v-if="events.length" class="cx-list">
                    <li v-for="e in events" :key="e.id"><div class="cx-list-main">
                        <span class="cx-chips"><StatusBadge :status="SEVERITY[e.severity]?.[0] ?? 'off'" :label="t(SEVERITY[e.severity]?.[1] ?? e.severity)" /><StatusBadge :status="EVENT_STATUS[e.status]?.[0] ?? 'off'" :label="t(EVENT_STATUS[e.status]?.[1] ?? e.status)" /></span>
                        <strong>{{ e.title }}</strong><small>{{ relative(e.last) }}</small>
                    </div></li>
                </ul>
                <EmptyState v-else :icon="ShieldAlert" :title="t('No events')" />
            </Panel>

            <Panel :title="t('Enforcement history')" :icon="ShieldAlert" flush>
                <ul v-if="actions.length" class="cx-list">
                    <li v-for="a in actions" :key="a.id"><div class="cx-list-main">
                        <span class="cx-chips"><strong>{{ t(ACTION_LABEL[a.action] ?? a.action) }}</strong><StatusBadge :status="ACTION_STATUS[a.status]?.[0] ?? 'off'" :label="t(ACTION_STATUS[a.status]?.[1] ?? a.status)" /></span>
                        <span v-if="a.reason">{{ a.reason }}</span><small>{{ dateTime(a.at) }}</small>
                    </div></li>
                </ul>
                <EmptyState v-else :icon="ShieldAlert" :title="t('Nothing here yet')" />
            </Panel>

            <Panel v-if="!member.admin" :title="t('Sanction this member')" :description="t('Suspending or revoking is your own decision here and is logged. It does not need the automatic sanctions switch.')" :icon="ShieldAlert">
                <form class="cx-form-grid" @submit.prevent="confirming = sanction.action">
                    <label class="cx-field">{{ t('Action') }}
                        <select v-model="sanction.action">
                            <option value="suspend">{{ t('Suspend for a time') }}</option><option value="revoke">{{ t('Revoke access') }}</option><option value="reactivate">{{ t('Reactivate') }}</option>
                        </select>
                    </label>
                    <label v-if="sanction.action === 'suspend'" class="cx-field">{{ t('Hours') }}<input v-model.number="sanction.hours" type="number" min="1" max="8760" required><small v-if="sanction.errors.hours" class="cx-error" role="alert">{{ sanction.errors.hours }}</small></label>
                    <label class="cx-field">{{ t('Reason') }}<input v-model="sanction.reason" maxlength="300"><small v-if="sanction.errors.action" class="cx-error" role="alert">{{ sanction.errors.action }}</small></label>
                    <div class="cx-actions"><button class="cx-btn is-primary">{{ t('Continue') }}</button></div>
                </form>
            </Panel>

            <Panel :title="t('Member data')" :icon="Download">
                <div class="cx-actions">
                    <a class="cx-btn" :href="memberUrls.export"><Download data-icon-role="inline" aria-hidden="true" /> {{ t('Download security data') }}</a>
                    <button type="button" class="cx-btn is-danger" @click="confirming = 'forget'"><Trash2 data-icon-role="inline" aria-hidden="true" /> {{ t('Delete security data') }}</button>
                </div>
                <p class="cx-hint">{{ t('Deleting removes this member\'s devices, sessions and security events. The audit log keeps that it happened.') }}</p>
            </Panel>
        </div>

        <ConfirmDialog :open="!!confirming && confirming !== 'forget'" :title="t('Are you sure?')" :confirm-label="t('Confirm')" :cancel-label="t('Cancel')" :busy="sanction.processing" danger @close="confirming = null" @confirm="doSanction">
            <p v-if="sanction.action === 'suspend'">{{ t(':name cannot use any server for :hours hours, and is signed out of the portal.', { name: member.name, hours: sanction.hours }) }}</p>
            <p v-else-if="sanction.action === 'revoke'">{{ t('This revokes :name\'s access to the servers.', { name: member.name }) }}</p>
            <p v-else>{{ t(':name gets access back.', { name: member.name }) }}</p>
        </ConfirmDialog>
        <ConfirmDialog :open="!!pendingChange" :title="pendingChange?.title ?? ''" :confirm-label="t('Confirm')" :cancel-label="t('Cancel')" :busy="changeBusy" @close="!changeBusy && (pendingChange = null)" @confirm="applyChange"><p>{{ pendingChange?.detail }}</p><p>{{ t('Check the selected device or session before confirming.') }}</p><p v-if="$page.props.errors?.id" class="cx-error" role="alert">{{ $page.props.errors.id }}</p></ConfirmDialog>
        <ConfirmDialog :open="confirming === 'forget'" :title="t('Delete security data?')" :confirm-label="t('Delete')" :cancel-label="t('Cancel')" danger @close="confirming = null" @confirm="post(memberUrls.forget); confirming = null">
            <p>{{ t('This cannot be undone.') }}</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminSecurityMember.css"></style>
