<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, MonitorPlay, MonitorSmartphone, Square } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxStatus from '../components/member/MxStatus.vue';
import { t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, streams: Array, devices: Array, maxStreams: Number, stopUrl: String, liveUrl: String, partial: Boolean });
const stopping = ref(false);
const selected = ref(null);
const form = useForm({ id: '' });
const page = usePage();
const currentStreams = ref(props.streams);
const partialCoverage = ref(props.partial);
let timer;
let controller;
let disposed = false;
async function refresh() {
    if (!props.liveUrl || disposed || document.hidden) return;
    clearTimeout(timer);
    controller?.abort();
    const request = new AbortController();
    controller = request;
    const timeout = setTimeout(() => request.abort(), 15000);
    try {
        const response = await fetch(props.liveUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store', signal: request.signal });
        if (!response.ok) throw new Error('Unavailable');
        const result = await response.json();
        if (result.streams !== null && !Array.isArray(result.streams)) throw new Error('Invalid snapshot');
        if (!disposed && controller === request && !request.signal.aborted) { currentStreams.value = result.streams; partialCoverage.value = result.partial; }
    } catch {
        if (!disposed && controller === request) currentStreams.value = null;
    } finally {
        clearTimeout(timeout);
        if (!disposed && controller === request && !document.hidden) timer = setTimeout(refresh, 30000);
    }
}
function visibility() { if (document.hidden) { clearTimeout(timer); controller?.abort(); } else refresh(); }
onMounted(() => { if (props.liveUrl) { timer = setTimeout(refresh, 30000); document.addEventListener('visibilitychange', visibility); } });
onBeforeUnmount(() => { disposed = true; clearTimeout(timer); controller?.abort(); document.removeEventListener('visibilitychange', visibility); });

function confirmStop(stream) {
    selected.value = stream;
    form.clearErrors();
    form.id = stream.id;
    stopping.value = true;
}

function stop() {
    form.post(props.stopUrl, { preserveScroll: true, onSuccess: () => { stopping.value = false; if (props.liveUrl) refresh(); else currentStreams.value = props.streams; } });
}
const plays = count => tc('{1} :count play|[2,*] :count plays', count);
</script>

<template>
    <AppShell :title="t('My devices')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <Link class="mx-link mx-small dev-back" :href="urls.access"><ArrowLeft :size="16" aria-hidden="true" />{{ t('My access') }}</Link>
                <h1>{{ t('My devices') }}</h1>
                <p>{{ t('What is playing on your accounts now, and the devices you used lately.') }}</p>
            </div>
        </header>
        <MxNotice v-if="page.flash?.notice" tone="ok" :title="page.flash.notice" role="status" />

        <div class="mx-split dev-split">
            <MxSection :title="t('Playing now')">
                <ul v-if="currentStreams?.length" class="mx-card mx-list">
                    <li v-for="stream in currentStreams" :key="stream.id">
                        <MonitorPlay :size="20" class="dev-icon" aria-hidden="true" />
                        <div class="mx-list-main"><strong class="mx-truncate">{{ stream.title }}</strong><span class="mx-muted mx-small">{{ stream.details }}</span></div>
                        <button v-if="stream.id && stream.canStop !== false" class="mx-btn mx-btn-small mx-btn-danger dev-stop" type="button" @click="confirmStop(stream)"><Square :size="15" aria-hidden="true" />{{ t('Stop') }}</button>
                    </li>
                </ul>
                <MxEmpty v-else-if="currentStreams === null" :icon="MonitorPlay" :title="t('Current streams are unavailable. Try again shortly.')" />
                <MxEmpty v-else :icon="MonitorPlay" :title="t('Nothing is playing on your accounts right now.')" />
                <p v-if="partialCoverage" class="mx-muted mx-small">{{ t('Some servers cannot verify your live streams.') }}</p>
                <p v-if="maxStreams" class="mx-muted mx-small">{{ tc('{1} Your account allows :count stream at a time.|[2,*] Your account allows :count streams at a time.', maxStreams) }}</p>
            </MxSection>

            <MxSection :title="t('Devices in the last 30 days')">
                <ul v-if="devices.length" class="mx-card mx-list">
                    <li v-for="device in devices" :key="`${device.device}-${device.player}`">
                        <MonitorSmartphone :size="20" class="dev-icon" aria-hidden="true" />
                        <div class="mx-list-main"><strong class="mx-truncate">{{ device.device }}</strong><span class="mx-muted mx-small">{{ [device.player, device.server].filter(Boolean).join(' · ') }}</span></div>
                        <div class="dev-plays"><strong>{{ plays(device.plays) }}</strong><span class="mx-muted mx-small">{{ device.last }}</span></div>
                    </li>
                </ul>
                <MxEmpty v-else :icon="MonitorSmartphone" :title="t('No plays in the last 30 days.')" :body="t('Devices you watch on show up here after you press play.')" />
            </MxSection>
        </div>

        <MxDialog :open="stopping" :title="t('Stop this stream?')" @close="stopping = false">
            <form id="stop-form" @submit.prevent="stop">
                <p>{{ selected?.title }} · {{ selected?.details }}</p>
                <p v-if="form.errors.id" class="mx-error" role="alert">{{ form.errors.id }}</p>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="stopping = false">{{ t('Cancel') }}</button>
                <button class="mx-btn mx-btn-danger" type="submit" form="stop-form" :disabled="form.processing">{{ t('Stop stream') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped>
.dev-back { display: inline-flex; align-items: center; gap: .3rem; width: fit-content; min-height: 2.75rem; }
.dev-split { grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); }
.dev-icon { flex: none; color: var(--mx-accent-text); }
.dev-plays { display: grid; flex: none; justify-items: end; text-align: right; }
.dev-stop { min-height: 2.75rem; }
.mx-card.mx-list { padding-block: .4rem; margin: 0; }
</style>
