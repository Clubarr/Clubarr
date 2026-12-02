<script setup>
import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';

const props = defineProps({ push: Object });
const page = usePage();
const state = ref('checking');
const busy = ref(false);
let registration;

onMounted(async () => {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        state.value = 'unavailable';
        return;
    }
    try {
        registration = await navigator.serviceWorker.register('/sw.js');
        state.value = Notification.permission === 'denied' ? 'blocked' : await registration.pushManager.getSubscription() ? 'on' : 'off';
    } catch {
        state.value = 'unavailable';
    }
});

async function update(url, endpoint) {
    const response = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
        body: JSON.stringify({ endpoint }),
    });
    if (!response.ok) throw new Error();
}

async function change() {
    busy.value = true;
    try {
        const ready = await navigator.serviceWorker.ready;
        if (state.value === 'on') {
            const subscription = await ready.pushManager.getSubscription();
            if (subscription) {
                await update(props.push.unsubscribe, subscription.endpoint);
                await subscription.unsubscribe();
            }
            state.value = 'off';
        } else {
            if (await Notification.requestPermission() !== 'granted') {
                state.value = Notification.permission === 'denied' ? 'blocked' : 'off';
                return;
            }
            const raw = atob(props.push.publicKey.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(props.push.publicKey.length / 4) * 4, '='));
            const subscription = await ready.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from(raw, char => char.charCodeAt(0)) });
            try {
                await update(props.push.subscribe, subscription.endpoint);
                state.value = 'on';
            } catch (error) {
                await subscription.unsubscribe();
                throw error;
            }
        }
    } catch {
        state.value = 'unavailable';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section class="surface section">
        <h2>Notifications on this device</h2>
        <p v-if="state === 'blocked'" class="muted">Notifications are blocked in your browser settings.</p>
        <p v-else-if="state === 'unavailable'" class="muted">Notifications are unavailable. On iPhone, open Clubarr from the home screen.</p>
        <p v-else-if="state === 'checking'" class="muted" role="status">Checking notifications…</p>
        <button v-else class="button secondary" type="button" :disabled="busy" @click="change">{{ state === 'on' ? 'Turn off notifications' : 'Turn on notifications' }}</button>
    </section>
</template>
