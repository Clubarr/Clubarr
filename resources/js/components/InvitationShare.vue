<script setup>
import { Copy, QrCode, Share2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { copyInvitationLink } from '../support/clipboard.js';

const props = defineProps({ link: String });
const input = ref(null);
const copied = ref(false);
const manualCopy = ref(false);
const showQr = ref(false);
const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function';
const qr = computed(() => {
    if (!showQr.value) return '';
    try {
        return window.clubarrQr(props.link);
    } catch {
        return '';
    }
});
watch(() => props.link, () => { copied.value = false; manualCopy.value = false; showQr.value = false; });

async function copy() {
    const link = props.link;
    copied.value = false;
    manualCopy.value = false;
    const ok = await copyInvitationLink(link, input.value);
    if (props.link !== link) return;
    copied.value = ok;
    manualCopy.value = !ok;
}

async function share() {
    try {
        await navigator.share({ title: 'Clubarr invitation', url: props.link });
    } catch (error) {
        if (error.name !== 'AbortError') input.value.select();
    }
}
</script>

<template>
    <div class="invitation-share" aria-live="polite">
        <label>Invitation link<input ref="input" :value="link" readonly @focus="$event.target.select()"></label>
        <div class="row-actions">
            <button type="button" class="button secondary" @click="copy"><Copy :size="16" /> {{ copied ? 'Copied' : 'Copy link' }}</button>
            <button v-if="canShare" type="button" class="button secondary" @click="share"><Share2 :size="16" /> Share</button>
            <button type="button" class="button secondary" :aria-expanded="showQr" @click="showQr = !showQr"><QrCode :size="16" /> QR code</button>
        </div>
        <p v-if="manualCopy" role="status">Could not copy automatically. Copy the selected link manually.</p>
        <div v-if="qr" class="auth-qr" role="img" aria-label="Invitation QR code" v-html="qr"></div>
        <p v-else-if="showQr" role="status">Could not create a QR code. You can still copy the link.</p>
    </div>
</template>

<style scoped>
.invitation-share { display: grid; gap: .65rem; }
.invitation-share label { display: grid; gap: .4rem; }
</style>
