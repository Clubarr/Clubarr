<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { Activity, ArrowUpRight, CirclePlay, Server, Ticket, Timer, Users } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, metrics: Object, servers: Array, watching: Array, addServer: String });
const cards = [
    { key: 'members', label: 'Active members', icon: Users },
    { key: 'invitations', label: 'Open invitations', icon: Ticket },
    { key: 'pending', label: 'Awaiting activation', icon: Timer },
    { key: 'servers', label: 'Media servers', icon: Server },
];
</script>

<template>
    <AppShell title="Overview" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <div><p class="eyebrow">Club management</p><h1>Overview</h1></div>
            <a v-if="addServer && !servers.length" class="button primary" :href="addServer">Add your first media server <ArrowUpRight :size="17" /></a>
            <Link v-else class="button primary" :href="urls.invitations">Manage invitations <ArrowUpRight :size="17" /></Link>
        </header>
        <div class="metric-grid">
            <article v-for="card in cards" :key="card.key" class="surface metric">
                <component :is="card.icon" :size="21" />
                <strong>{{ props.metrics[card.key] }}</strong><span>{{ card.label }}</span>
            </article>
        </div>
        <div class="dashboard-grid">
            <section v-if="servers" class="surface section">
                <h2><Server :size="20" /> Media servers</h2>
                <ul v-if="servers.length" class="lines">
                    <li v-for="server in servers" :key="server.id">
                        <div><strong>{{ server.name }}</strong><span>{{ server.type }}</span></div>
                        <span class="pill" :class="{ good: server.state === 'Online', caution: server.state === 'Needs attention' }">{{ server.state }}</span>
                    </li>
                </ul>
                <p v-else class="muted">Add a media server to start inviting members.</p>
            </section>
            <section class="surface section">
                <h2><Activity :size="20" /> Streaming now</h2>
                <Deferred data="watching">
                    <template #fallback><p class="muted" role="status">Loading streams…</p></template>
                    <ul v-if="watching?.length" class="lines">
                        <li v-for="(stream, index) in watching" :key="index">
                            <CirclePlay :size="19" />
                            <div><strong>{{ stream.title }}</strong><span>{{ stream.who }} <template v-if="stream.player">· {{ stream.player }}</template></span></div>
                        </li>
                    </ul>
                    <p v-else class="muted">No streams reported.</p>
                </Deferred>
            </section>
        </div>
    </AppShell>
</template>
