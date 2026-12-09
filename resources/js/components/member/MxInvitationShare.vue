<script setup>
import { Copy, QrCode, Share2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { copyInvitationLink } from '../../support/clipboard.js';
import { t } from '../../support/i18n.js';

// An invitation link to copy, share or scan. The member look of the shared InvitationShare.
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
        await navigator.share({ title: t('Clubarr invitation'), url: props.link });
    } catch (error) {
        if (error.name !== 'AbortError') input.value.select();
    }
}
</script>

<template>
    <div class="mx-share" aria-live="polite">
        <label class="mx-field"><span>{{ t('Invitation link') }}</span><input ref="input" class="mx-input" :value="link" readonly @focus="$event.target.select()"></label>
        <div class="mx-share-row">
            <button type="button" class="mx-btn mx-btn-primary" @click="copy"><Copy :size="16" aria-hidden="true" />{{ copied ? t('Copied') : t('Copy link') }}</button>
            <button v-if="canShare" type="button" class="mx-btn" @click="share"><Share2 :size="16" aria-hidden="true" />{{ t('Share') }}</button>
            <button type="button" class="mx-btn" :aria-expanded="showQr" @click="showQr = !showQr"><QrCode :size="16" aria-hidden="true" />{{ t('QR code') }}</button>
        </div>
        <p v-if="manualCopy" role="status" class="mx-muted">{{ t('Could not copy automatically. Copy the selected link manually.') }}</p>
        <div v-if="qr" class="mx-share-qr" role="img" :aria-label="t('Invitation QR code')" v-html="qr"></div>
        <p v-else-if="showQr" class="mx-muted" role="status">{{ t('Could not create a QR code. You can still copy the link.') }}</p>
    </div>
</template>

<style scoped>
.mx-share { display: grid; gap: .75rem; }
.mx-share-row { display: flex; flex-wrap: wrap; gap: .5rem; }
.mx-share-qr { width: min(100%, 12rem); padding: .5rem; border-radius: var(--mx-radius-sm); background: #fff; }
.mx-share-qr :deep(svg) { display: block; width: 100%; }
</style>
