<script setup>
import { Save } from '../../../theme/icons.js';

defineProps({ label: { type: String, default: 'Save settings' }, processing: Boolean, disabled: Boolean, errors: Object });
</script>

<template>
    <div class="cx-settings-actions">
        <ul v-if="Object.keys(errors ?? {}).length" class="cx-error cx-settings-errors" role="alert">
            <li v-for="(error, field) in errors" :key="field">{{ error }}</li>
        </ul>
        <div class="cx-actions">
            <button type="submit" class="cx-btn is-primary" :disabled="processing || disabled" :aria-busy="processing">
                <Save data-icon-role="action" aria-hidden="true" />{{ processing ? 'Saving…' : label }}
            </button>
            <slot />
        </div>
    </div>
</template>
