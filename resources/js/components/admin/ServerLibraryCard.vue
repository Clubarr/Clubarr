<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Database } from 'lucide-vue-next';
import { number } from '../../support/format.js';

defineProps({ library: { type: Object, required: true } });
</script>

<template>
    <article class="ms-library-card">
        <header><span class="ms-library-icon"><Database :size="21" aria-hidden="true" /></span><div><h3>{{ library.name }}</h3><span>{{ library.kind || 'Unknown type' }}</span></div></header>
        <dl><div><dt>Stored account scopes</dt><dd>{{ number(library.accountScopes) }}</dd></div><div v-if="library.invitationScopes !== null"><dt>Invitation scopes</dt><dd>{{ number(library.invitationScopes) }}</dd></div></dl>
        <Link :href="library.detailUrl" class="cx-btn">Review references <ArrowRight :size="15" aria-hidden="true" /></Link>
    </article>
</template>

<style scoped>
.ms-library-card { display: grid; gap: .75rem; min-width: 0; border: 1px solid var(--cx-line); border-radius: .75rem; padding: 1rem; }
.ms-library-card header { display: flex; align-items: center; gap: .65rem; min-width: 0; }
.ms-library-card header > div { min-width: 0; overflow-wrap: anywhere; }
.ms-library-card h3 { margin: 0 0 .15rem; }
.ms-library-icon { display: grid; place-items: center; width: 2.5rem; height: 2.5rem; border-radius: .65rem; background: var(--cx-surface-2); color: var(--cx-accent); flex: none; }
.ms-library-card header span:not(.ms-library-icon), .ms-library-card dt { color: var(--cx-muted); font-size: .78rem; }
.ms-library-card dl { display: grid; gap: .45rem; margin: 0; }
.ms-library-card dl > div { display: flex; justify-content: space-between; gap: .5rem; }
.ms-library-card dd { margin: 0; font-weight: 650; }
.ms-library-card .cx-btn { justify-content: space-between; min-height: 2.75rem; }
</style>
