<script setup>
import { router } from '@inertiajs/vue3';
import { CornerDownLeft, FileText, MessagesSquare, Search, Server, Ticket, UserRound } from '../../../theme/icons.js';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { searchAdminPages } from '../../support/adminNavigation.js';

/**
 * The global search (Ctrl/Cmd+K): pages from the navigation are matched in
 * the browser; members, invitations, servers and support conversations come
 * from the server, which returns only what the viewer may open.
 */
const props = defineProps({ open: Boolean, pages: { type: Array, default: () => [] }, searchUrl: String });
const emit = defineEmits(['close']);
const dialog = ref(null);
const input = ref(null);
const query = ref('');
const remote = ref([]);
const loading = ref(false);
const selected = ref(0);
const icons = { member: UserRound, invitation: Ticket, server: Server, ticket: MessagesSquare };
const sections = { member: 'Members', invitation: 'Invitations', server: 'Media servers', ticket: 'Support' };

const pageResults = computed(() => {
    const q = query.value.trim().toLowerCase();
    const list = searchAdminPages(props.pages, q);
    return (q ? list : list.slice(0, 12)).map(p => ({ type: 'page', label: p.label, detail: p.group, url: p.url, icon: p.icon ?? FileText }));
});
const results = computed(() => [...pageResults.value, ...remote.value.map(r => ({ ...r, icon: icons[r.type] ?? FileText }))]);
const grouped = computed(() => {
    const out = [];
    results.value.forEach((item, index) => {
        const section = item.type === 'page' ? 'Pages' : (sections[item.type] ?? 'Results');
        if (!out.length || out[out.length - 1].section !== section) out.push({ section, items: [] });
        out[out.length - 1].items.push({ ...item, index });
    });
    return out;
});

let timer;
let controller;
watch(query, value => {
    selected.value = 0;
    clearTimeout(timer);
    controller?.abort();
    if (value.trim().length < 2) {
        remote.value = [];
        loading.value = false;
        return;
    }
    loading.value = true;
    timer = setTimeout(async () => {
        controller = new AbortController();
        try {
            const response = await fetch(`${props.searchUrl}?q=${encodeURIComponent(value.trim())}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
            remote.value = response.ok && !response.redirected ? ((await response.json()).results ?? []) : [];
        } catch (error) {
            if (error.name !== 'AbortError') remote.value = [];
        } finally {
            loading.value = false;
        }
    }, 220);
});

watch(() => props.open, async open => {
    if (!dialog.value) return;
    if (open) {
        query.value = '';
        remote.value = [];
        if (!dialog.value.open) dialog.value.showModal?.();
        await nextTick();
        input.value?.focus();
    } else if (dialog.value.open) {
        dialog.value.close();
    }
}, { flush: 'post' });
onUnmounted(() => { clearTimeout(timer); controller?.abort(); });

function go(item) {
    if (!item) return;
    emit('close');
    router.visit(item.url);
}
function move(step) {
    const count = results.value.length;
    if (!count) return;
    selected.value = (selected.value + step + count) % count;
    nextTick(() => document.getElementById(`cx-result-${selected.value}`)?.scrollIntoView({ block: 'nearest' }));
}
</script>

<template>
    <dialog ref="dialog" class="cx-dialog cx-palette" aria-label="Search" @close="emit('close')" @click.self="emit('close')">
        <div class="cx-palette-input">
            <Search data-icon-role="navigation" aria-hidden="true" />
            <input ref="input" v-model="query" type="search" role="combobox" aria-label="Search" placeholder="Search members, invitations, servers or pages"
                aria-autocomplete="list" aria-controls="cx-results" :aria-expanded="results.length > 0"
                :aria-activedescendant="results.length ? `cx-result-${selected}` : undefined"
                autocomplete="off" maxlength="80" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go(results[selected])">
        </div>
        <ul id="cx-results" class="cx-palette-results" role="listbox" aria-label="Results">
            <template v-for="group in grouped" :key="group.section">
                <li class="cx-palette-section" role="presentation">{{ group.section }}</li>
                <li v-for="item in group.items" :id="`cx-result-${item.index}`" :key="`${item.type}-${item.url}`" class="cx-palette-item" role="option"
                    :aria-selected="item.index === selected" @mousemove="selected = item.index" @click="go(item)">
                    <component :is="item.icon" data-icon-role="action" aria-hidden="true" />
                    <span>{{ item.label }}</span>
                    <small v-if="item.detail">{{ item.detail }}</small>
                </li>
            </template>
            <li v-if="!results.length" class="cx-empty" role="presentation">{{ loading ? 'Searching…' : 'Nothing matches.' }}</li>
        </ul>
        <div class="cx-palette-foot" aria-hidden="true">
            <span><kbd class="cx-kbd">↑</kbd> <kbd class="cx-kbd">↓</kbd> move</span>
            <span><kbd class="cx-kbd"><CornerDownLeft data-icon-role="key" /></kbd> open</span>
            <span><kbd class="cx-kbd">Esc</kbd> close</span>
            <span v-if="loading" class="cx-search-pending" role="status">Searching…</span>
        </div>
    </dialog>
</template>
