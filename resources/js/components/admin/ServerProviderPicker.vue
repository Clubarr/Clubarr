<script setup>
import { Server } from 'lucide-vue-next';
import { providerDetails } from '../../support/serverConnection.js';

defineProps({ types: { type: Object, required: true }, modelValue: String, disabled: Boolean });
const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div class="ms-provider-grid" role="group" aria-label="Media server provider">
        <button v-for="(label, type) in types" :key="type" type="button" class="ms-provider-choice" :class="['provider-' + type, { selected: modelValue === type }]" :aria-pressed="modelValue === type" :disabled="disabled" @click="emit('update:modelValue', type)">
            <span class="ms-provider-mark"><Server :size="24" aria-hidden="true" /></span>
            <strong>{{ label }}</strong>
            <span>{{ providerDetails[type]?.access }}</span>
            <small>{{ providerDetails[type]?.credential }}</small>
        </button>
    </div>
</template>

<style scoped>
.ms-provider-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; }
.ms-provider-choice { --provider: var(--cx-accent); text-align: left; display: grid; align-content: start; gap: .4rem; border: 1px solid var(--cx-line); border-radius: .75rem; padding: 1rem; background: var(--cx-surface); color: var(--cx-text); cursor: pointer; min-width: 0; overflow-wrap: anywhere; }
.ms-provider-choice:hover, .ms-provider-choice.selected { border-color: var(--cx-accent); }
.ms-provider-choice.selected { outline: 1px solid var(--cx-accent); background: var(--cx-surface-2); }
.ms-provider-choice:disabled { cursor: not-allowed; opacity: .7; }
.provider-plex { --provider: #d7a348; }
.provider-jellyfin { --provider: #747de7; }
.provider-emby { --provider: #53a76b; }
.provider-silo { --provider: #3a98bf; }
.ms-provider-mark { display: grid; place-items: center; width: 2.8rem; height: 2.8rem; border-radius: .65rem; background: color-mix(in srgb, var(--provider) 12%, var(--cx-surface)); color: var(--provider); }
.ms-provider-choice strong { font-size: 1.05rem; }
.ms-provider-choice span:not(.ms-provider-mark), .ms-provider-choice small { color: var(--cx-muted); font-size: .8rem; }
@media (max-width: 520px) { .ms-provider-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .ms-provider-choice { padding: .8rem; } }
</style>
