<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from 'lucide-vue-next';
import { requestStates } from '../support/requestStates.js';

defineProps({ entries: { type: Array, default: () => [] }, requestsUrl: String });

const pending = ['queued', 'processing', 'imported', 'partial_ready'];
</script>

<template>
    <div class="request-history">
        <h3>Recent requests</h3>
        <ul class="req-list">
            <li v-for="entry in entries" :key="entry.key">
                <div>
                    <strong>{{ entry.title }}<template v-if="entry.season"> · Season {{ entry.season }}</template></strong>
                    <span v-if="entry.server" class="muted">{{ entry.server }}</span>
                    <span v-if="entry.season && entry.canVerify" class="muted">{{ entry.playable }} of {{ entry.cost }} episodes ready</span>
                    <span v-if="entry.refund" class="muted">
                        {{ entry.refund }} {{ entry.refund === 1 ? 'request returned' : 'requests returned' }}
                    </span>
                    <span v-else-if="entry.deadline && pending.includes(entry.status) && entry.fulfilled < entry.cost" class="muted">
                        Quota return deadline {{ entry.deadline }}
                    </span>
                </div>
                <div class="req-side">
                    <span class="pill" :class="{ good: entry.status === 'available' }">
                        <span class="dot" aria-hidden="true"></span>{{ requestStates[entry.status] ?? entry.status }}
                    </span>
                    <a v-if="entry.watch" class="text-link" :href="entry.watchLink ?? entry.watch" target="_blank" rel="noopener noreferrer">
                        Watch on {{ entry.server }}
                    </a>
                    <Link v-else class="text-link" :href="requestsUrl + '#' + (entry.anchor ?? 'history-heading')">View status</Link>
                </div>
            </li>
        </ul>
        <a class="text-link" :href="requestsUrl + '#history-heading'">All requests <ArrowUpRight :size="16" /></a>
    </div>
</template>

<style scoped>
.request-history { margin-top: 1.2rem; }
.request-history h3 { font-size: .9rem; margin-bottom: .55rem; }
.req-list { display: grid; list-style: none; padding: 0; margin: 0 0 .9rem; }
.req-list li { display: flex; align-items: flex-start; justify-content: space-between; gap: .7rem; padding: .78rem 0; border-top: 1px solid var(--line); }
.req-list li > div { display: grid; gap: .16rem; min-width: 0; }
.req-list strong { font-size: .9rem; font-weight: 660; overflow-wrap: anywhere; }
.req-side { justify-items: end; flex: none; }
.pill { display: inline-flex; align-items: center; gap: .36rem; }
.dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex: none; }
</style>
