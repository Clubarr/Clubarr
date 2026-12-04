<script setup>
import { ArrowUpRight, Play, Tv } from 'lucide-vue-next';

defineProps({ account: Object });

const states = { active: 'Ready to watch', pending: 'Setup needed', inactive: 'Access inactive', unavailable: 'Server unavailable' };
const hints = {
    plex: 'Accept the server invite in Plex to start watching.',
    silo: 'Use your setup link to finish creating your Silo account.',
};
</script>

<template>
    <article class="surface server" :class="'server--' + account.status">
        <span class="glyph" aria-hidden="true"><Tv :size="21" /></span>

        <div class="server-text">
            <p class="kind">{{ account.type }}</p>
            <h3>{{ account.name }}</h3>
            <p v-if="account.status === 'pending'" class="muted">
                {{ hints[account.kind] ?? 'Finish setting up your server account.' }}
            </p>
            <p v-else-if="account.status === 'active' && account.username" class="muted">{{ account.username }}</p>
            <p v-else-if="account.status === 'inactive'" class="muted">Check your membership and server account.</p>
            <p v-else-if="account.status === 'unavailable'" class="muted">We cannot reach this server right now.</p>
        </div>

        <div class="server-side">
            <span class="pill" :class="{ good: account.status === 'active', caution: account.status === 'pending' }">
                <span class="dot" aria-hidden="true"></span>{{ states[account.status] }}
            </span>

            <a v-if="account.watch" class="button primary" :href="account.watch" target="_blank" rel="noopener noreferrer">
                <Play :size="16" aria-hidden="true" /> Open {{ account.type }}
            </a>
            <a v-else-if="account.status === 'pending' && account.kind === 'plex'" class="button primary"
                href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer">
                Open Plex invitations <ArrowUpRight :size="16" aria-hidden="true" />
            </a>
            <a v-else class="button secondary" :href="account.setup">
                {{ account.status === 'pending' ? 'Finish setup' : 'View access' }} <ArrowUpRight :size="16" aria-hidden="true" />
            </a>
        </div>
    </article>
</template>

<style scoped>
.server {
    display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: .9rem;
    padding: 1rem 1.05rem; position: relative; overflow: hidden;
    transition: transform .26s cubic-bezier(.16, 1, .3, 1), border-color .26s ease, box-shadow .26s ease;
}
.server:hover {
    transform: translateY(-2px);
    border-color: color-mix(in srgb, var(--accent) 34%, var(--line));
    box-shadow: 0 18px 40px -24px rgba(0, 0, 0, .85);
}
.server::before { content: ""; position: absolute; inset-inline-start: 0; inset-block: 0; width: 2px; background: transparent; }
.server--pending::before { background: var(--accent); }
.server--inactive, .server--unavailable { opacity: .74; }
.glyph {
    display: grid; place-items: center; width: 2.7rem; height: 2.7rem; border-radius: .65rem;
    color: var(--accent); background: color-mix(in srgb, var(--accent) 12%, var(--panel));
}
.server-text { display: grid; gap: .14rem; min-width: 0; overflow-wrap: anywhere; }
.server-text h3 { margin: 0; }
.server-text p { margin: 0; }
.kind { color: var(--quiet); font-size: .76rem; font-weight: 700; text-transform: uppercase; letter-spacing: .09em; }
.server-side { grid-column: 1 / -1; display: grid; gap: .5rem; justify-items: stretch; }
.pill { display: inline-flex; align-items: center; gap: .36rem; width: fit-content; }
.dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex: none; }
.pill.caution .dot { animation: pulse 2.1s ease-in-out infinite; }
@keyframes pulse { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: .35; transform: scale(.78); } }

@media (min-width: 37rem) {
    .server { grid-template-columns: auto minmax(0, 1fr) auto; }
    .server-side { grid-column: 3; justify-items: end; }
}
@media (prefers-reduced-motion: reduce) {
    .server { transition: none; }
    .pill.caution .dot { animation: none; }
}
</style>
