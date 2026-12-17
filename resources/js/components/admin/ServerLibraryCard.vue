<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Database } from '../../../theme/icons.js';
import { number } from '../../support/format.js';

defineProps({ library: { type: Object, required: true } });
</script>

<template>
    <article class="ms-library-card">
        <header><span class="ms-library-icon"><Database data-icon-role="metric" aria-hidden="true" /></span><div><h3>{{ library.name }}</h3><span>{{ library.kind || 'Unknown type' }}</span></div></header>
        <dl><div><dt>Stored account scopes</dt><dd>{{ number(library.accountScopes) }}</dd></div><div v-if="library.invitationScopes !== null"><dt>Invitation scopes</dt><dd>{{ number(library.invitationScopes) }}</dd></div></dl>
        <Link :href="library.detailUrl" class="cx-btn">Review references <ArrowRight data-icon-role="inline" aria-hidden="true" /></Link>
    </article>
</template>

<style scoped src="../../../theme/components/admin/ServerLibraryCard.css"></style>
