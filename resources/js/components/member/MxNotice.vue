<script setup>
import { CircleAlert, CircleCheck, CircleX, Info } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({ tone: { type: String, default: 'info' }, title: String });
const icon = computed(() => ({ ok: CircleCheck, warn: CircleAlert, fail: CircleX }[props.tone] ?? Info));
</script>

<template>
    <div class="mx-notice" :class="`is-${tone}`" :role="tone === 'fail' ? 'alert' : undefined">
        <component :is="icon" :size="20" aria-hidden="true" />
        <div class="mx-notice-body">
            <strong v-if="title">{{ title }}</strong>
            <div v-if="$slots.default"><slot /></div>
            <div v-if="$slots.actions" class="mx-notice-actions"><slot name="actions" /></div>
        </div>
    </div>
</template>
