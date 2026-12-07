<script setup>
import { usePage } from '@inertiajs/vue3';
import { CircleCheck } from 'lucide-vue-next';
import { computed } from 'vue';

// The flash message the server sends after an action.
const page = usePage();
const notice = computed(() => page.flash?.notice ?? page.props.successMessage);
</script>

<template>
    <p v-if="notice" class="cx-notice is-ok" role="status"><CircleCheck :size="17" aria-hidden="true" />{{ notice }}</p>
</template>
