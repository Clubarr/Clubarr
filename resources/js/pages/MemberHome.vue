<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight, CalendarDays, Clapperboard, Play, Sparkles } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';

defineProps({ site: Object, viewer: Object, urls: Object, current: String, accounts: Array, expires: String, announcements: Array, maintenance: Array });
</script>

<template>
    <AppShell title="Home" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="welcome">
            <div><p class="eyebrow">{{ site.name }}</p><h1>Welcome, {{ viewer.name }}</h1>
            <p v-if="expires" class="expiry"><CalendarDays :size="18" /> Access expires {{ expires }}</p></div>
            <Clapperboard :size="132" :stroke-width=".7" class="welcome-mark" aria-hidden="true" />
        </header>
        <article v-for="announcement in announcements" :key="announcement.id" class="surface section notice">
            <h2>{{ announcement.title }}</h2><p>{{ announcement.body }}</p>
        </article>
        <section v-if="maintenance.length" class="surface section notice">
            <h2>Planned maintenance</h2>
            <ul class="lines"><li v-for="entry in maintenance" :key="entry.id"><div>
                <strong>{{ entry.description }}</strong><span v-if="entry.note">{{ entry.note }}</span>
            </div></li></ul>
        </section>
        <section v-if="urls.requests" class="surface section request-shortcut">
            <div><h2><Sparkles :size="18" /> Requests</h2><p class="muted">Find a film or series and track your requests.</p></div>
            <a class="button secondary" :href="urls.requests">Open requests <ArrowUpRight :size="16" /></a>
        </section>
        <section>
            <div class="section-heading"><h2>Your servers</h2><Link class="text-link" :href="urls.access">Manage access <ArrowUpRight :size="16" /></Link></div>
            <div v-if="accounts.length" class="member-grid">
                <article v-for="account in accounts" :key="account.id" class="surface member-card">
                    <div class="server-mark"><Clapperboard :size="24" /></div>
                    <div><span class="muted">{{ account.type }}</span><h3>{{ account.name }}</h3>
                    <span v-if="account.username" class="muted">{{ account.username }}</span></div>
                    <span class="pill" :class="{ good: account.status === 'active', caution: account.status === 'pending' }">{{ account.label }}</span>
                    <a v-if="account.watch" class="button primary" :href="account.watch" target="_blank" rel="noopener noreferrer"><Play :size="16" /> Watch now</a>
                    <Link v-else-if="account.status === 'pending'" class="button secondary" :href="urls.access">Finish setup <ArrowUpRight :size="16" /></Link>
                </article>
            </div>
            <div v-else class="surface section"><h3>No media access yet</h3><p class="muted">Your servers will appear here when an invitation gives you access.</p><a class="button secondary" :href="urls.join">Enter invitation code</a></div>
        </section>
    </AppShell>
</template>
