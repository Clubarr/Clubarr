<script setup>
import { ArrowUpRight, CalendarDays, Clapperboard, Play } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, accounts: Array, expires: String });
</script>

<template>
    <AppShell title="Home" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="welcome">
            <div><p class="eyebrow">{{ site.name }}</p><h1>Welcome, {{ viewer.name }}</h1>
            <p v-if="expires" class="expiry"><CalendarDays :size="18" /> Access expires {{ expires }}</p></div>
            <Clapperboard :size="132" :stroke-width=".7" class="welcome-mark" aria-hidden="true" />
        </header>
        <section>
            <div class="section-heading"><h2>Your servers</h2><a class="text-link" :href="urls.access">Manage access <ArrowUpRight :size="16" /></a></div>
            <div v-if="accounts.length" class="member-grid">
                <article v-for="account in accounts" :key="account.id" class="surface member-card">
                    <div class="server-mark"><Clapperboard :size="24" /></div>
                    <div><span class="muted">{{ account.type }}</span><h3>{{ account.name }}</h3>
                    <span v-if="account.username" class="muted">{{ account.username }}</span></div>
                    <span class="pill" :class="{ good: account.status === 'active', caution: account.status === 'pending' }">{{ account.label }}</span>
                    <a v-if="account.watch" class="button primary" :href="account.watch" target="_blank" rel="noopener noreferrer"><Play :size="16" /> Watch now</a>
                    <a v-else-if="account.status === 'pending'" class="button secondary" :href="urls.access">Finish setup <ArrowUpRight :size="16" /></a>
                </article>
            </div>
            <div v-else class="surface section"><h3>No media access yet</h3><p class="muted">Your servers will appear here when an invitation gives you access.</p></div>
        </section>
    </AppShell>
</template>
