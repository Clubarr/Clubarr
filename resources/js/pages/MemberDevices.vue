<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, MonitorPlay, Square } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, streams: Array, devices: Array, maxStreams: Number, stopUrl: String });
const page = usePage();
const editor = ref(null);
const selected = ref(null);
const form = useForm({ id: '' });

async function confirmStop(stream) {
    selected.value = stream;
    form.clearErrors();
    form.id = stream.id;
    await nextTick();
    editor.value.showModal();
}

function stop() {
    form.post(props.stopUrl, { preserveScroll: true, onSuccess: () => editor.value.close() });
}
</script>

<template>
    <AppShell title="My devices" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div>
                <Link class="text-link" :href="urls.access"><ArrowLeft :size="16" /> My access</Link>
                <h1>My devices</h1>
            </div>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <h2><MonitorPlay :size="20" /> Playing now</h2>
            <ul v-if="streams?.length" class="lines">
                <li v-for="stream in streams" :key="stream.id">
                    <div><strong>{{ stream.title }}</strong><span>{{ stream.details }}</span></div>
                    <button v-if="stream.id" class="button secondary" type="button" @click="confirmStop(stream)"><Square :size="15" /> Stop</button>
                </li>
            </ul>
            <p v-else class="muted">{{ streams === null ? 'Current streams are unavailable. Try again shortly.' : 'Nothing is playing on your accounts right now.' }}</p>
            <p v-if="maxStreams" class="muted">Your account allows {{ maxStreams }} {{ maxStreams === 1 ? 'stream' : 'streams' }} at a time.</p>
        </section>
        <section class="surface section">
            <h2>Devices in the last 30 days</h2>
            <ul v-if="devices.length" class="lines">
                <li v-for="device in devices" :key="`${device.device}-${device.player}`">
                    <div><strong>{{ device.device }}</strong><span>{{ [device.player, device.server].filter(Boolean).join(' · ') }}</span></div>
                    <div><strong>{{ device.plays }} {{ device.plays === 1 ? 'play' : 'plays' }}</strong><span>{{ device.last }}</span></div>
                </li>
            </ul>
            <p v-else class="muted">No plays in the last 30 days.</p>
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="stop-stream">
            <form @submit.prevent="stop">
                <h2 id="stop-stream">Stop this stream?</h2>
                <p>{{ selected?.title }} · {{ selected?.details }}</p>
                <p v-if="form.errors.id" class="errors" role="alert">{{ form.errors.id }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" autofocus @click="editor.close()">Cancel</button>
                    <button class="button primary" :disabled="form.processing">Stop stream</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>
