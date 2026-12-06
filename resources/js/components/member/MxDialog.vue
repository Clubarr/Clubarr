<script setup>
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { t } from '../../support/i18n.js';

// A modal on the native <dialog>: focus moves in, Escape closes, focus returns to what opened it.
const props = defineProps({ open: Boolean, title: { type: String, required: true } });
const emit = defineEmits(['close']);
const dialog = ref(null);
const id = useId();
let opener = null;

watch(() => props.open, async open => {
    await nextTick();
    const element = dialog.value;
    if (!element) return;
    if (open && !element.open) {
        opener = document.activeElement;
        element.showModal();
    } else if (!open && element.open) {
        element.close();
    }
}, { immediate: true });

function closed() {
    // Escape already asked to close (cancel); closing then fires this again, so only tell once.
    if (props.open) emit('close');
    opener?.focus?.();
    opener = null;
}
onBeforeUnmount(() => { if (dialog.value?.open) dialog.value.close(); });
</script>

<template>
    <dialog ref="dialog" class="mx-dialog" :aria-labelledby="`${id}-title`" @close="closed" @cancel.prevent="emit('close')">
        <div class="mx-dialog-body">
            <h2 :id="`${id}-title`">{{ title }}</h2>
            <slot />
            <div class="mx-dialog-actions">
                <slot name="actions"><button type="button" class="mx-btn" @click="emit('close')">{{ t('Close') }}</button></slot>
            </div>
        </div>
    </dialog>
</template>
