<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, MonitorPlay, MonitorSmartphone, Square } from 'lucide-vue-next';
import { ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxSection from '../components/member/MxSection.vue';
import MxStatus from '../components/member/MxStatus.vue';
import { t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, streams: Array, devices: Array, maxStreams: Number, stopUrl: String });
const stopping = ref(false);
const selected = ref(null);
const form = useForm({ id: '' });
const page = usePage();

function confirmStop(stream) {
    selected.value = stream;
    form.clearErrors();
    form.id = stream.id;
    stopping.value = true;
}

function stop() {
    form.post(props.stopUrl, { preserveScroll: true, onSuccess: () => { stopping.value = false; } });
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
                <ul v-if="streams?.length" class="mx-card mx-list">
                    <li v-for="stream in streams" :key="stream.id">
                        <MonitorPlay :size="20" class="dev-icon" aria-hidden="true" />
                        <div class="mx-list-main"><strong class="mx-truncate">{{ stream.title }}</strong><span class="mx-muted mx-small">{{ stream.details }}</span></div>
                        <button v-if="stream.id" class="mx-btn mx-btn-small mx-btn-danger dev-stop" type="button" @click="confirmStop(stream)"><Square :size="15" aria-hidden="true" />{{ t('Stop') }}</button>
                    </li>
                </ul>
                <MxEmpty v-else-if="streams === null" :icon="MonitorPlay" :title="t('Current streams are unavailable. Try again shortly.')" />
                <MxEmpty v-else :icon="MonitorPlay" :title="t('Nothing is playing on your accounts right now.')" />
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
