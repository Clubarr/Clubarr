<script setup>
import { Inbox } from 'lucide-vue-next';

defineProps({ title: String, text: String, icon: { type: [Object, Function], default: () => Inbox } });
</script>

<template>
    <div class="cx-empty">
        <component :is="icon" :size="26" aria-hidden="true" />
        <strong>{{ title }}</strong>
        <p v-if="text">{{ text }}</p>
        <slot />
    </div>
</template>
