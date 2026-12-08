<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Download, LogOut, MonitorSmartphone } from 'lucide-vue-next';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxStatus from '../components/member/MxStatus.vue';
import { dateTime } from '../support/format.js';
import { t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, devices: Array, browsers: Array, sessions: Array });
const page = usePage();
const reporting = ref(null);
const ending = ref(null);
const out = useForm({});
const sessionAction = useForm({ id: '' });
const allOthers = ref(false);
const report = () => { if (!out.processing && reporting.value) out.post(reporting.value.reportUrl, { preserveScroll: true, onSuccess: () => { reporting.value = null; } }); };
const endSession = () => {
    if (sessionAction.processing || !ending.value || ending.value.current) return;
    sessionAction.id = ending.value.id;
    sessionAction.post(props.urls.endSession, { preserveScroll: true, onSuccess: () => { ending.value = null; } });
};
const others = useForm({});
const signOutOthers = () => {
    if (others.processing || !allOthers.value) return;
    others.post(props.urls.signOutOthers, { preserveScroll: true, onSuccess: () => { allOthers.value = false; } });
};
</script>

<template>
    <AppShell :title="t('Devices and sign-ins')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <Link class="mx-link mx-small sec-back" :href="urls.account"><ArrowLeft :size="16" aria-hidden="true" />{{ t('My account') }}</Link>
                <h1>{{ t('Devices and sign-ins') }}</h1>
                <p>{{ t('See where your account is used. If something looks wrong, sign out or report the device.') }}</p>
            </div>
        </header>
        <MxNotice v-if="page.flash?.notice" tone="ok" :title="page.flash.notice" role="status" />

        <MxSection :title="t('Signed-in browsers')">
            <ul v-if="sessions.length" class="mx-card mx-list">
                <li v-for="s in sessions" :key="s.id">
                    <LogOut :size="20" class="sec-icon" aria-hidden="true" />
                    <div class="mx-list-main"><strong class="mx-truncate">{{ s.agent || t('Unknown browser') }}</strong><span class="mx-muted mx-small">{{ [s.ip, dateTime(s.last)].filter(Boolean).join(' · ') }}</span></div>
                    <MxStatus v-if="s.current" status="info" :label="t('This browser')" />
                    <button v-else class="mx-btn mx-btn-small sec-btn" type="button"  :disabled="others.processing || sessionAction.processing" @click="sessionAction.clearErrors(); ending = s">{{ t('Sign out') }}<span class="sr-only"> {{ s.agent }}</span></button>
                </li>
            </ul>
            <MxEmpty v-else :icon="LogOut" :title="t('No signed-in browsers.')" />
            <button v-if="sessions.length > 1" class="mx-btn sec-btn" type="button"  :disabled="others.processing || sessionAction.processing" @click="allOthers = true"><LogOut :size="16" aria-hidden="true" />{{ t('Sign out everywhere else') }}</button>
        </MxSection>

        <MxSection :title="t('Devices on the media servers')" :intro="t('Devices that played something on your accounts. Some servers do not report every detail.')">
            <ul v-if="devices.length" class="mx-card mx-list">
                <li v-for="d in devices" :key="d.id">
                    <MonitorSmartphone :size="20" class="sec-icon" aria-hidden="true" />
                    <div class="mx-list-main">
                        <strong class="mx-truncate">{{ d.name || d.client }}</strong>
                        <span class="mx-muted mx-small">{{ [d.client, d.platform, d.server].filter(Boolean).join(' · ') }}</span>
                        <span class="mx-muted mx-small">{{ t('Last used :time', { time: dateTime(d.last) }) }}<template v-if="d.ip"> · {{ d.ip }}</template><template v-if="d.country"> · {{ d.country }}</template></span>
                    </div>
                    <MxStatus v-if="d.blocked" status="fail" :label="t('Blocked')" />
                    <button v-else class="mx-btn mx-btn-small mx-btn-danger sec-btn" type="button" @click="reporting = d">{{ t('This isn\'t my device') }}<span class="sr-only"> {{ d.name || d.client }}</span></button>
                </li>
            </ul>
            <MxEmpty v-else :icon="MonitorSmartphone" :title="t('No devices seen yet.')" />
        </MxSection>

        <MxSection :title="t('Remembered browsers')" :intro="t('Browsers you chose to remember when you signed in.')">
            <ul v-if="browsers.length" class="mx-card mx-list">
                <li v-for="b in browsers" :key="b.id"><div class="mx-list-main"><strong class="mx-truncate">{{ b.name }}</strong><span class="mx-muted mx-small">{{ b.last_used_at ? t('Last used :time', { time: dateTime(b.last_used_at) }) : t('Not available') }}</span></div></li>
            </ul>
            <MxEmpty v-else :icon="MonitorSmartphone" :title="t('No remembered browsers.')" />
        </MxSection>

        <MxSection :title="t('Your data')">
            <p class="mx-muted">{{ t('Download what Clubarr keeps about your devices, sign-ins and security notes.') }}</p>
            <a class="mx-btn sec-btn" :href="urls.export"><Download :size="16" aria-hidden="true" />{{ t('Download my security data') }}</a>
        </MxSection>

        <MxDialog :open="!!reporting" :title="t('This isn\'t my device')" @close="reporting = null">
            <form id="report-form" @submit.prevent="report">
                <p>{{ t('We will tell the club admins that :name is not yours so they can look at it. If you think someone knows your password, change it.', { name: reporting?.name || reporting?.client || '' }) }}</p>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="reporting = null">{{ t('Cancel') }}</button>
                <button class="mx-btn mx-btn-danger" type="submit" form="report-form" :disabled="out.processing">{{ t('Report this device') }}</button>
            </template>
        </MxDialog>
        <MxDialog :open="!!ending" :title="t('Sign out this browser?')" @close="!sessionAction.processing && (ending = null)">
            <form id="end-form" @submit.prevent="endSession"><p>{{ ending?.agent }}</p><p v-if="sessionAction.errors.id" class="mx-error" role="alert">{{ sessionAction.errors.id }}</p></form>
            <template #actions>
                <button type="button" class="mx-btn" @click="ending = null">{{ t('Cancel') }}</button>
                <button class="mx-btn mx-btn-danger" type="submit" form="end-form" :disabled="sessionAction.processing">{{ t('Sign out') }}</button>
            </template>
        </MxDialog>
        <MxDialog :open="allOthers" :title="t('Sign out everywhere else')" @close="!others.processing && (allOthers = false)"><p>{{ t('This signs out other Clubarr browsers, not media server apps.') }}</p><template #actions><button type="button" class="mx-btn" :disabled="others.processing" @click="allOthers = false">{{ t('Cancel') }}</button><button type="button" class="mx-btn mx-btn-danger" :disabled="others.processing" @click="signOutOthers">{{ t('Sign out everywhere else') }}</button></template></MxDialog>
    </AppShell>
</template>

<style scoped>
.sec-back { display: inline-flex; align-items: center; gap: .3rem; width: fit-content; min-height: 2.75rem; }
.sec-icon { flex: none; color: var(--mx-accent-text); }
.sec-btn { min-height: 2.75rem; }
.mx-card.mx-list { padding-block: .4rem; margin: 0; }
</style>
