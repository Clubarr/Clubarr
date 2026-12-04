<script setup>
import { Deferred, Link } from '@inertiajs/vue3';
import { ArrowUpRight, CircleHelp, Clapperboard, RotateCw, Search, Server, Sparkles } from 'lucide-vue-next';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import HomeHero from '../components/HomeHero.vue';
import QuotaRing from '../components/QuotaRing.vue';
import RequestList from '../components/RequestList.vue';
import ResumeRail from '../components/ResumeRail.vue';
import ResumeRailSkeleton from '../components/ResumeRailSkeleton.vue';
import Reveal from '../components/Reveal.vue';
import ServerCard from '../components/ServerCard.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, accounts: Array, expires: String, expired: Boolean,
    announcements: Array, maintenance: Array, readyRequests: Number, requestQuota: Object, recentRequests: Array, resume: Array,
});

const hasActive = computed(() => props.accounts.some(account => account.status === 'active'));
// The hero offers the title the member is furthest into, so the main action is one click.
const resumeTop = computed(() => props.resume?.[0] ?? null);
</script>

<template>
    <AppShell title="Home" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <Reveal>
            <HomeHero :viewer="viewer" :urls="urls" :expires="expires" :expired="expired"
                :accounts="accounts" :request-quota="requestQuota" :resume-top="resumeTop" />
        </Reveal>

        <Reveal v-for="announcement in announcements" :key="announcement.id">
            <article class="surface section notice">
                <h2>{{ announcement.title }}</h2>
                <p>{{ announcement.body }}</p>
            </article>
        </Reveal>

        <Reveal v-if="readyRequests">
            <section class="surface section notice">
                <h2>{{ readyRequests === 1 ? 'A request is ready to watch' : `${readyRequests} requests are ready to watch` }}</h2>
                <Link class="text-link" :href="urls.requests + '#history-heading'">My requests <ArrowUpRight :size="16" /></Link>
            </section>
        </Reveal>

        <Reveal v-if="hasActive">
            <section aria-labelledby="resume-heading">
                <div class="section-heading">
                    <h2 id="resume-heading"><RotateCw :size="18" /> Continue watching</h2>
                    <Link class="text-link" :href="urls.stats">My statistics <ArrowUpRight :size="16" /></Link>
                </div>
                <Deferred data="resume">
                    <template #fallback><ResumeRailSkeleton /></template>
                    <ResumeRail v-if="resume?.length" :items="resume" />
                    <p v-else class="muted">Nothing in progress right now.</p>
                </Deferred>
            </section>
        </Reveal>

        <div class="home-layout" :class="{ 'has-requests': requestQuota }">
            <div class="home-main">
                <Reveal v-if="urls.find && hasActive">
                    <form :action="urls.find" class="surface section title-search">
                        <label for="home-title">Where can I watch it?</label>
                        <div class="title-search-row">
                            <input id="home-title" type="search" name="q" minlength="2" maxlength="100" placeholder="Film or series title" required>
                            <button class="button primary"><Search :size="17" /> Search</button>
                        </div>
                    </form>
                </Reveal>

                <Reveal>
                    <section aria-labelledby="home-servers">
                        <div class="section-heading">
                            <h2 id="home-servers"><Server :size="18" /> Your servers</h2>
                            <Link class="text-link" :href="urls.access">Manage access <ArrowUpRight :size="16" /></Link>
                        </div>
                        <div v-if="accounts.length" class="server-list">
                            <ServerCard v-for="account in accounts" :key="account.id" :account="account" />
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
                </Reveal>

                <Reveal v-if="maintenance.length">
                    <section class="surface section notice">
                        <h2>Planned maintenance</h2>
                        <ul class="lines">
                            <li v-for="entry in maintenance" :key="entry.id">
                                <div><strong>{{ entry.description }}</strong><span v-if="entry.note">{{ entry.note }}</span></div>
                            </li>
                        </ul>
                    </section>
                </Reveal>

                <Reveal>
                    <div class="home-links">
                        <Link class="text-link" :href="urls.stats">My statistics <ArrowUpRight :size="16" /></Link>
                        <Link class="text-link" :href="urls.help"><CircleHelp :size="17" /> Get help</Link>
                    </div>
                </Reveal>
            </div>

            <Reveal v-if="requestQuota" :delay="0.08">
                <section class="surface section home-requests" aria-labelledby="home-requests">
                    <h2 id="home-requests"><Sparkles :size="20" /> Requests</h2>
                    <QuotaRing v-if="requestQuota.canSubmit" :remaining="requestQuota.remaining" :limit="requestQuota.limit ?? 0" />
                    <p v-else class="muted">Activate server access to send a request.</p>
                    <Link class="button primary request-action" :href="urls.requests">
                        {{ requestQuota.canSubmit && requestQuota.remaining !== 0 ? 'Request a title' : 'View requests' }}
                        <ArrowUpRight :size="16" aria-hidden="true" />
                    </Link>
                    <Deferred data="recentRequests">
                        <template #fallback><p class="muted request-history" role="status">Loading recent requests…</p></template>
                        <RequestList v-if="recentRequests?.length" :entries="recentRequests" :requests-url="urls.requests" />
                    </Deferred>
                </section>
            </Reveal>
        </div>
    </AppShell>
</template>

<style scoped>
.notice { border-inline-start: 2px solid var(--accent); }
.notice h2 { margin-bottom: .4rem; }
.home-layout, .home-main, .server-list { display: grid; gap: 1rem; min-width: 0; }
.home-main { gap: 1.25rem; }
.section-heading h2 { display: flex; align-items: center; gap: .55rem; margin: 0; }
.section-heading h2 svg { color: var(--accent); }
.no-server { display: flex; align-items: flex-start; gap: 1rem; }
.server-symbol {
    display: grid; place-items: center; flex: 0 0 auto; width: 2.75rem; height: 2.75rem; border-radius: .65rem;
    color: var(--accent); background: color-mix(in srgb, var(--accent) 12%, var(--panel));
}
.title-search label { display: block; margin-bottom: .65rem; }
.title-search-row { display: flex; flex-wrap: wrap; gap: .6rem; }
.title-search-row input { flex: 1 1 12rem; min-width: 0; }
.home-requests { align-self: start; }
.home-requests h2 { margin-bottom: .9rem; }
.request-action { width: 100%; justify-content: center; }
.home-links { display: flex; flex-wrap: wrap; gap: 1rem; }

@media (min-width: 68rem) {
    .home-layout.has-requests { grid-template-columns: minmax(0, 1fr) minmax(16rem, 20rem); align-items: start; }
}
</style>
