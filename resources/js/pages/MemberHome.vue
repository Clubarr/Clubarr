<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { ArrowUpRight, CalendarDays, CircleHelp, Clapperboard, Play, Search, Sparkles, Tv } from 'lucide-vue-next';
import AppShell from '../components/AppShell.vue';
import { requestStates } from '../support/requestStates.js';

defineProps({
    site: Object, viewer: Object, urls: Object, current: String, accounts: Array, expires: String, expired: Boolean,
    announcements: Array, maintenance: Array, readyRequests: Number, requestQuota: Object, recentRequests: Array, resume: Array,
});

const states = { active: 'Ready to watch', pending: 'Setup needed', inactive: 'Access inactive', unavailable: 'Server unavailable' };
</script>

<template>
    <AppShell title="Home" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="home-heading">
            <h1>Welcome, {{ viewer.name }}</h1>
            <p v-if="expires" class="expiry"><CalendarDays :size="17" /> {{ expired ? 'Access ended' : 'Access ends' }} {{ expires }}</p>
        </header>

        <article v-for="announcement in announcements" :key="announcement.id" class="surface section notice">
            <h2>{{ announcement.title }}</h2><p>{{ announcement.body }}</p>
        </article>

        <section v-if="readyRequests" class="surface section notice">
            <h2>{{ readyRequests === 1 ? 'A request is ready to watch' : `${readyRequests} requests are ready to watch` }}</h2>
            <Link class="text-link" :href="urls.requests + '#history-heading'">My requests <ArrowUpRight :size="16" /></Link>
        </section>

        <div class="home-layout" :class="{ 'has-requests': requestQuota }">
            <div class="home-main">
                <form v-if="urls.find && accounts.some(account => account.status === 'active')" :action="urls.find" class="surface section title-search">
                    <label for="home-title">Where can I watch it?</label>
                    <div class="title-search-row">
                        <input id="home-title" type="search" name="q" minlength="2" maxlength="100" placeholder="Film or series title" required>
                        <button class="button primary"><Search :size="17" /> Search</button>
                    </div>
                </form>
                <Deferred v-if="accounts.some(account => account.status === 'active')" data="resume">
                    <template #fallback><p class="muted" role="status">Loading viewing progress…</p></template>
                    <section v-if="resume?.length" class="surface section" aria-labelledby="resume-heading">
                        <h2 id="resume-heading">Continue watching</h2>
                        <ul class="lines">
                            <li v-for="item in resume" :key="item.key" class="resume-entry">
                                <div>
                                    <strong>{{ item.title }}</strong>
                                    <span>{{ item.server }} · {{ item.percent }}% watched</span>
                                    <progress :value="item.percent" max="100" :aria-label="item.title + ' viewing progress'"></progress>
                                </div>
                                <a class="button secondary" :href="item.watch" target="_blank" rel="noopener noreferrer"><Play :size="16" /> Open {{ item.server }}</a>
                            </li>
                        </ul>
                    </section>
                </Deferred>
                <section aria-labelledby="home-servers">
                    <div class="section-heading home-section-heading">
                        <h2 id="home-servers">Your servers</h2>
                        <Link class="text-link" :href="urls.access">Manage access <ArrowUpRight :size="16" /></Link>
                    </div>
                    <div v-if="accounts.length" class="server-list">
                        <article v-for="account in accounts" :key="account.id" class="surface server-card" :class="'server--' + account.status">
                            <div class="server-symbol"><Tv :size="22" aria-hidden="true" /></div>
                            <div class="server-text">
                                <p class="server-type">{{ account.type }}</p>
                                <h3>{{ account.name }}</h3>
                                <p v-if="account.status === 'pending'" class="muted">
                                    {{ account.kind === 'plex' ? 'Accept the server invite in Plex to start watching.' :
                                        account.kind === 'silo' ? 'Use your setup link to finish creating your Silo account.' : 'Finish setting up your server account.' }}
                                </p>
                                <p v-else-if="account.status === 'active' && account.username" class="muted">{{ account.username }}</p>
                                <p v-else-if="account.status === 'inactive'" class="muted">Check your membership and server account.</p>
                            </div>
                            <span class="pill server-state" :class="{ good: account.status === 'active', caution: account.status === 'pending' }">{{ states[account.status] }}</span>
                            <a v-if="account.watch" class="button primary server-action" :href="account.watch" target="_blank" rel="noopener noreferrer">
                                <Play :size="16" aria-hidden="true" /> Open {{ account.type }}
                            </a>
                            <a v-else-if="account.status === 'pending' && account.kind === 'plex'" class="button primary server-action"
                                href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer">
                                Open Plex invitations <ArrowUpRight :size="16" aria-hidden="true" />
                            </a>
                            <a v-else class="button secondary server-action" :href="account.setup">
                                {{ account.status === 'pending' ? 'Finish setup' : 'View access' }} <ArrowUpRight :size="16" aria-hidden="true" />
                            </a>
                        </article>
                    </div>
                    <div v-else class="surface section no-server">
                        <div class="server-symbol"><Clapperboard :size="22" aria-hidden="true" /></div>
                        <div>
                            <h3>No servers connected</h3>
                            <p class="muted">Open your invitation link or enter the code to get access.</p>
                            <Link class="button secondary" :href="urls.join">Enter invitation code</Link>
                        </div>
                    </div>
                </section>

                <section v-if="maintenance.length" class="surface section notice">
                    <h2>Planned maintenance</h2>
                    <ul class="lines"><li v-for="entry in maintenance" :key="entry.id"><div>
                        <strong>{{ entry.description }}</strong><span v-if="entry.note">{{ entry.note }}</span>
                    </div></li></ul>
                </section>
                <div class="home-links">
                    <Link class="text-link" :href="urls.stats">My statistics <ArrowUpRight :size="16" /></Link>
                    <Link class="text-link" :href="urls.help"><CircleHelp :size="17" /> Get help</Link>
                </div>
            </div>

            <section v-if="requestQuota" class="surface section home-requests" aria-labelledby="home-requests">
                <h2 id="home-requests"><Sparkles :size="20" /> Requests</h2>
                <div class="quota" v-if="requestQuota.canSubmit">
                    <strong>{{ requestQuota.remaining === null ? 'Unlimited' : requestQuota.remaining }}</strong>
                    <span class="muted">{{ requestQuota.remaining === null ? 'requests' : 'requests remaining this week' }}</span>
                    <progress v-if="requestQuota.limit > 0" :value="requestQuota.remaining" :max="requestQuota.limit" aria-label="Weekly requests remaining"></progress>
                </div>
                <p v-else class="muted">Activate server access to send a request.</p>
                <Link class="button primary request-action" :href="urls.requests">
                    {{ requestQuota.canSubmit && requestQuota.remaining !== 0 ? 'Request a title' : 'View requests' }}
                    <ArrowUpRight :size="16" aria-hidden="true" />
                </Link>
                <Deferred data="recentRequests">
                    <template #fallback><p class="muted request-history" role="status">Loading recent requests…</p></template>
                    <div v-if="recentRequests?.length" class="request-history">
                        <h3>Recent requests</h3>
                        <ul class="lines">
                            <li v-for="entry in recentRequests" :key="entry.key">
                                <div>
                                    <strong>{{ entry.title }}<template v-if="entry.season"> · Season {{ entry.season }}</template></strong>
                                    <span v-if="entry.server" class="muted">{{ entry.server }}</span>
                                    <span v-if="entry.season && entry.canVerify" class="muted">{{ entry.playable }} of {{ entry.cost }} episodes ready</span>
                                    <span v-if="entry.refund" class="muted">{{ entry.refund }} {{ entry.refund === 1 ? 'request returned' : 'requests returned' }}</span>
                                    <span v-else-if="entry.deadline && ['queued', 'processing', 'imported', 'partial_ready'].includes(entry.status) && entry.fulfilled < entry.cost" class="muted">Quota return deadline {{ entry.deadline }}</span>
                                </div>
                                <div>
                                    <span class="pill" :class="{ good: entry.status === 'available' }">{{ requestStates[entry.status] ?? entry.status }}</span>
                                    <a v-if="entry.watch" class="text-link" :href="entry.watchLink ?? entry.watch" target="_blank" rel="noopener noreferrer">Watch on {{ entry.server }}</a>
                                    <Link v-else class="text-link" :href="urls.requests + '#' + (entry.anchor ?? 'history-heading')">View status</Link>
                                </div>
                            </li>
                        </ul>
                        <a class="text-link" :href="urls.requests + '#history-heading'">All requests <ArrowUpRight :size="16" /></a>
                    </div>
                </Deferred>
            </section>
        </div>
    </AppShell>
</template>

<style scoped>
.home-heading { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .75rem; margin-bottom: 1.65rem; }
.home-heading h1, .home-heading p, .home-section-heading h2 { margin: 0; }
.home-layout, .home-main, .server-list { display: grid; gap: 1rem; min-width: 0; }
.home-main { gap: 1.25rem; }
.server-card { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: .75rem; padding: 1rem; }
.server--pending { border-inline-start: .2rem solid var(--accent); }
.server-symbol { display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: .65rem; color: var(--accent); background: color-mix(in srgb, var(--accent) 12%, var(--panel)); }
.server-text { overflow-wrap: anywhere; }
.server-text h3 { margin: .15rem 0 .25rem; font-size: 1.15rem; }
.server-text p { margin: 0; }
.server-type { color: var(--quiet); font-size: .85rem; }
.server-state { grid-column: 2; justify-self: start; }
.server-action { grid-column: 1 / -1; justify-self: stretch; justify-content: center; }
.no-server { display: flex; align-items: flex-start; gap: 1rem; }
.no-server .server-symbol { flex: 0 0 auto; }
.title-search label { margin-bottom: .65rem; }
.title-search-row { display: flex; flex-wrap: wrap; gap: .6rem; }
.title-search-row input { flex: 1 1 12rem; min-width: 0; }
.resume-entry { flex-wrap: wrap; }
.resume-entry progress { width: min(12rem, 100%); height: .4rem; accent-color: var(--accent); }
.home-requests { align-self: start; }
.home-requests h2 { margin-bottom: .75rem; }
.quota { display: grid; gap: .15rem; margin-bottom: .9rem; }
.quota strong { font-size: clamp(1.7rem, 4vw, 2.35rem); line-height: 1.15; font-variant-numeric: tabular-nums; }
.quota progress { width: 100%; margin-top: .55rem; height: .4rem; accent-color: var(--accent); }
.request-action { width: 100%; justify-content: center; }
.request-history { margin-top: 1.2rem; }
.request-history h3 { font-size: .95rem; margin-bottom: .55rem; }
.request-history .lines li { flex-wrap: wrap; }
.request-history .lines li > div { flex-basis: 9rem; }
.home-links { display: flex; flex-wrap: wrap; gap: 1rem; }

@media (min-width: 37rem) {
    .server-card { grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; }
    .server-state { grid-row: 2; grid-column: 2; }
    .server-action { grid-column: 3; grid-row: 1 / span 2; }
}
@media (min-width: 68rem) {
    .home-layout.has-requests { grid-template-columns: minmax(0, 1fr) minmax(16rem, 20rem); align-items: start; }
}
</style>
