<script setup>
import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { t } from '../../support/i18n.js';
import MxStatus from './MxStatus.vue';

// Web push on this device: the browser asks for permission, Clubarr keeps only the endpoint.
const props = defineProps({ push: { type: Object, required: true } });
const page = usePage();
const state = ref('checking');
const busy = ref(false);
const failed = ref(false);

onMounted(async () => {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        state.value = 'unavailable';
        return;
    }
    try {
        const registration = await navigator.serviceWorker.register('/sw.js');
        state.value = Notification.permission === 'denied' ? 'blocked' : (await registration.pushManager.getSubscription()) ? 'on' : 'off';
    } catch {
        state.value = 'unavailable';
    }
});

async function update(url, endpoint) {
    const response = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
        body: JSON.stringify({ endpoint }),
    });
    if (!response.ok) throw new Error(String(response.status));
}

async function change() {
    busy.value = true;
    failed.value = false;
    try {
        const ready = await navigator.serviceWorker.ready;
        if (state.value === 'on') {
            const subscription = await ready.pushManager.getSubscription();
            if (subscription) {
                await update(props.push.unsubscribe, subscription.endpoint);
                await subscription.unsubscribe();
            }
            state.value = 'off';
            return;
        }
        if ((await Notification.requestPermission()) !== 'granted') {
            state.value = Notification.permission === 'denied' ? 'blocked' : 'off';
            return;
        }
        const key = props.push.publicKey;
        const raw = atob(key.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(key.length / 4) * 4, '='));
        const subscription = await ready.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from(raw, char => char.charCodeAt(0)) });
        try {
            await update(props.push.subscribe, subscription.endpoint);
            state.value = 'on';
        } catch (error) {
            await subscription.unsubscribe();
            throw error;
        }
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="push">
        <div class="push-text">
            <strong>{{ t('Notifications on this device') }}</strong>
            <span v-if="state === 'blocked'" class="mx-muted mx-small">{{ t('Notifications are blocked in this browser. Allow them in the browser settings.') }}</span>
            <span v-else-if="state === 'unavailable'" class="mx-muted mx-small">{{ t('This browser cannot show notifications. On iPhone, add Clubarr to the home screen and open it from there.') }}</span>
            <span v-else-if="state === 'checking'" class="mx-muted mx-small" role="status">{{ t('Checking this device…') }}</span>
            <span v-else class="mx-muted mx-small">{{ state === 'on' ? t('This device gets the messages you turn on for push.') : t('Turn on to get push messages on this device.') }}</span>
            <span v-if="failed" class="mx-error" role="alert">{{ t('That did not work. Try again in a moment.') }}</span>
        </div>
        <MxStatus v-if="state === 'on'" status="active" :label="t('On')" />
        <button v-if="state === 'on' || state === 'off'" class="mx-btn mx-btn-small" :class="state === 'off' ? 'mx-btn-primary' : ''" type="button" :disabled="busy" @click="change">
            {{ state === 'on' ? t('Turn off on this device') : t('Turn on for this device') }}
        </button>
    </div>
</template>

<style scoped>
.push { display: flex; align-items: center; gap: .75rem 1rem; flex-wrap: wrap; }
.push-text { display: grid; gap: .15rem; flex: 1 1 16rem; min-width: 0; }
</style>
