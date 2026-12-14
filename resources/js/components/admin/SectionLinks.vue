<script setup>
import { onMounted, onUnmounted, ref } from 'vue';

defineProps({ label: String, sections: Array });
const active = ref('');
function syncFragment() {
    active.value = window.location.hash.slice(1);
}
onMounted(() => {
    syncFragment();
    window.addEventListener('hashchange', syncFragment);
});
onUnmounted(() => window.removeEventListener('hashchange', syncFragment));
</script>

<template>
    <nav class="cx-section-links" :aria-label="label">
        <a v-for="section in sections" :key="section.id" :href="'#' + section.id" class="cx-btn"
            :aria-current="active === section.id ? 'location' : undefined">{{ section.label }}</a>
    </nav>
</template>
