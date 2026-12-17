<script setup>
import { X } from '../../../theme/icons.js';
import { ref, watch } from 'vue';

// A native <dialog>: focus is kept inside and Escape closes it. A destructive
// action can ask for a typed word or a checkbox before the button works.
const props = defineProps({
    open: Boolean, title: String, confirmLabel: { type: String, default: 'Confirm' }, cancelLabel: { type: String, default: 'Cancel' },
    danger: Boolean, busy: Boolean, acknowledge: String,
});
const emit = defineEmits(['confirm', 'close']);
const dialog = ref(null);
const understood = ref(false);

watch(() => props.open, open => {
    understood.value = false;
    if (!dialog.value) return;
    if (open && !dialog.value.open) dialog.value.showModal?.();
    if (!open && dialog.value.open) dialog.value.close();
}, { flush: 'post' });
</script>

<template>
    <dialog ref="dialog" class="cx-dialog" :aria-label="title" @close="emit('close')" @cancel.prevent="emit('close')">
        <form method="dialog" @submit.prevent="emit('confirm')">
            <div class="cx-dialog-head">
                <h2>{{ title }}</h2>
                <button type="button" class="cx-icon-btn" aria-label="Close" @click="emit('close')"><X data-icon-role="feedback" /></button>
            </div>
            <div class="cx-dialog-body">
                <slot />
                <label v-if="acknowledge" class="cx-check"><input v-model="understood" type="checkbox" required> {{ acknowledge }}</label>
            </div>
            <div class="cx-dialog-foot">
                <button type="button" class="cx-btn" @click="emit('close')">{{ cancelLabel }}</button>
                <button class="cx-btn" :class="danger ? 'is-danger' : 'is-primary'" :disabled="busy || (acknowledge && !understood)">{{ confirmLabel }}</button>
            </div>
        </form>
    </dialog>
</template>
