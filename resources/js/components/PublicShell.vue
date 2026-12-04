<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { Clapperboard } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps({ title: String, wide: Boolean });
const page = usePage();
const brand = computed(() => page.props.branding);
</script>

<template>
    <Head :title="`${title} · ${brand.name}`" />
    <main class="public-layout" :class="{ wide, 'custom-body': $slots.body }">
        <a class="brand public-brand" href="/">
            <img v-if="brand.logo" class="brand-mark" :src="brand.logo" alt="">
            <span v-else class="brand-icon"><Clapperboard :size="20" /></span>
            <span>{{ brand.name }}</span>
        </a>
        <slot name="body">
            <section class="surface section public-card">
                <h1>{{ title }}</h1>
                <slot />
            </section>
        </slot>
    </main>
</template>

<style>
.public-layout { width: min(100% - 2rem, 34rem); margin: clamp(2rem, 8vh, 5rem) auto; }
.public-layout.wide { width: min(100% - 2rem, 48rem); }
.public-layout.custom-body { width: min(100% - 2rem, 68rem); }
.public-brand { width: fit-content; margin: 0 0 1.25rem; }
.public-card h1 { margin: 0 0 .75rem; font-size: clamp(1.7rem, 5vw, 2.8rem); line-height: 1.1; }
.public-form { display: grid; gap: .85rem; margin-top: 1.25rem; }
.public-form label, .public-form fieldset { display: grid; gap: .35rem; min-width: 0; }
.public-form fieldset { border: 1px solid var(--line); border-radius: .6rem; padding: .8rem; }
.public-form fieldset label { display: flex; align-items: baseline; gap: .55rem; }
.public-form legend { font-weight: 650; }
.public-form .honeypot { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
</style>
