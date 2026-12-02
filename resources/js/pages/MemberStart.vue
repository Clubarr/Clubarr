<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRight, ArrowUpRight, Play } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, guides: Array, accounts: Array, helpText: String });
</script>

<template>
    <AppShell title="Get started" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Get started</h1>
            <Link class="button primary" :href="urls.access">My access <ArrowRight :size="18" /></Link>
        </header>
        <section v-for="guide in guides" :key="guide.id" class="surface section">
            <h2>{{ guide.title }}</h2>
            <p v-if="guide.server" class="muted">{{ guide.server }}</p>
            <div v-html="guide.html"></div>
            <a v-if="guide.buttonUrl && guide.buttonLabel" class="button secondary" :href="guide.buttonUrl" target="_blank" rel="noopener noreferrer">
                {{ guide.buttonLabel }} <ArrowUpRight :size="16" />
            </a>
        </section>
        <div class="dashboard-grid">
            <section v-for="account in accounts" :key="account.id" class="surface section">
                <h2>{{ account.name }}</h2>
                <p class="muted">{{ account.type }}</p>
                <p v-if="account.claimUrl">Choose your username and password on {{ account.name }}.</p>
                <p v-else-if="account.pending && account.plex">Accept the invitation in Plex or open the email from Plex. The server will then appear in your Plex apps.</p>
                <a v-if="account.claimUrl" :href="account.claimUrl" class="button primary" target="_blank" rel="noopener noreferrer">Finish on {{ account.name }} <ArrowUpRight :size="16" /></a>
                <template v-if="account.apps.length">
                    <p>Install the {{ account.type }} app on your device. On a TV, search for it in your app store.</p>
                    <ul class="lines">
                        <li v-for="[label, url] in account.apps" :key="url">
                            <a class="text-link" :href="url" target="_blank" rel="noopener noreferrer">{{ label }} <ArrowUpRight :size="14" /></a>
                        </li>
                    </ul>
                </template>
                <p v-if="account.plex">Sign in to the app with your Plex account.</p>
                <p v-else>Add <a class="text-link" :href="account.openUrl" target="_blank" rel="noopener noreferrer">{{ account.openUrl }}</a> in the app and sign in<span v-if="account.username"> as <strong>{{ account.username }}</strong></span> with the password you chose.</p>
                <a :href="account.watchUrl" class="button secondary" target="_blank" rel="noopener noreferrer"><Play :size="16" /> Open {{ account.name }}</a>
            </section>
        </div>
        <section v-if="helpText" class="surface section">
            <h2>Good to know</h2>
            <p class="start-help">{{ helpText }}</p>
        </section>
    </AppShell>
</template>

<style scoped>
.start-help { white-space: pre-wrap; overflow-wrap: anywhere; }
</style>
