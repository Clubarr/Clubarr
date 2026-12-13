<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { BellRing, CircleAlert, ClipboardList, Info, OctagonAlert, ShieldCheck } from '../../../theme/icons.js';
import Panel from './Panel.vue';
import EmptyState from './EmptyState.vue';
import { attentionSummary, filterAttention, attentionLink } from '../../support/dashboardAttention.js';

const props = defineProps({ rows: Array });
const level = ref('all');
const search = ref('');
const expanded = ref(false);
const levels = [
    { key: 'all', label: 'All' }, { key: 'critical', label: 'Critical' },
    { key: 'warning', label: 'Warning' }, { key: 'task', label: 'To do' },
    { key: 'info', label: 'Info' }, { key: 'other', label: 'Other' },
];
const icons = { critical: OctagonAlert, warning: CircleAlert, task: ClipboardList, info: Info, other: Info };
const summary = computed(() => attentionSummary(props.rows));
const matches = computed(() => filterAttention(props.rows, level.value, search.value));
const shown = computed(() => expanded.value ? matches.value : matches.value.slice(0, 6));
const label = key => levels.find(item => item.key === key)?.label ?? 'Other';
const link = row => attentionLink(row.url, typeof window === 'undefined' ? null : window.location.href);
watch([level, search], () => { expanded.value = false; });
</script>

<template>
    <Panel title="Attention &amp; actions" :icon="BellRing" description="Prioritized items from your permitted dashboard">
        <div class="attention-body">
            <template v-if="Array.isArray(rows)">
                <div class="attention-summary">
                    <div><small>Actionable items</small><strong>{{ summary.actionable }}</strong></div>
                    <div><small>Critical</small><strong :class="{ 'critical-count': summary.critical }">{{ summary.critical }}</strong></div>
                    <div><small>Warnings</small><strong>{{ summary.warning }}</strong></div>
                </div>
                <div v-if="rows.length" class="attention-filters">
                    <label class="sr-only" for="dashboard-attention-search">Search attention items</label>
                    <input id="dashboard-attention-search" v-model="search" type="search" placeholder="Search attention items" aria-label="Search attention items" maxlength="100">
                    <div class="attention-chips" role="group" aria-label="Filter attention by priority">
                        <button v-for="item in levels.filter(item => item.key !== 'other' || summary.other)" :key="item.key" type="button" class="cx-btn" :aria-pressed="level === item.key" @click="level = item.key">{{ item.label }} {{ item.key === 'all' ? summary.total : summary[item.key] }}</button>
                    </div>
                </div>
                <EmptyState v-if="!rows.length" :icon="ShieldCheck" title="All clear" text="No attention items in your permitted overview." />
                <template v-else>
                    <p class="cx-hint" role="status">Showing {{ shown.length }} of {{ matches.length }} matching items · {{ summary.total }} total</p>
                    <EmptyState v-if="!matches.length" title="No matching items" text="Change the priority or search to see other items." />
                    <ul v-else class="attention-list">
                        <li v-for="(row, index) in shown" :key="index">
                            <span class="cx-attention-icon" :class="'is-' + row.level"><component :is="icons[row.level] ?? Info" data-icon-role="feedback" aria-hidden="true" /></span>
                            <div class="attention-copy">
                                <small>{{ label(row.level) }}</small><strong>{{ row.title }}</strong><span>{{ row.detail }}</span>
                                <component v-if="link(row)" :is="link(row).external ? 'a' : Link" :href="link(row).href" class="cx-btn"
                                    v-bind="link(row).external ? { target: '_blank', rel: 'noopener noreferrer' } : {}">{{ row.action ?? 'Open' }}</component>
                            </div>
                        </li>
                    </ul>
                    <button v-if="matches.length > 6" type="button" class="cx-btn" @click="expanded = !expanded">{{ expanded ? 'Show fewer' : 'Show all ' + matches.length }}</button>
                    <p class="cx-hint">Actions open review pages; no changes are made from this panel.</p>
                </template>
            </template>
            <EmptyState v-else title="Attention data unavailable" text="No current attention snapshot is available." />
        </div>
    </Panel>
</template>

<style scoped src="../../../theme/components/admin/DashboardAttention.css"></style>
