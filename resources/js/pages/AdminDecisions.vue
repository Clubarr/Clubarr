<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import AdminSupportNav from '../components/AdminSupportNav.vue';
import AppShell from '../components/AppShell.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, records: Object, status: String, statuses: Object, search: String, sort: String });
const page = usePage();
const isWish = computed(() => props.current === 'admin-wishes');
const title = computed(() => isWish.value ? 'Member wishes' : 'Access extensions');
const filters = reactive({ status: props.status, search: props.search ?? '', sort: props.sort ?? 'votes' });
const editor = ref(null);
const selected = ref(null);
const decision = useForm({ decision: '', days: 30, answer: '' });
const removal = useForm({});
const approving = computed(() => decision.decision === 'approved');
const actionLabel = computed(() => ({ approved: 'Approve extension', added: 'Mark as added', declined: 'Decline' })[decision.decision]);

watch(() => [props.status, props.search, props.sort], ([status, search, sort]) => Object.assign(filters, { status, search: search ?? '', sort: sort ?? 'votes' }));

function search() {
    const data = isWish.value ? filters : { status: filters.status };
    router.get(isWish.value ? props.urls.adminWishes : props.urls.adminExtensions, data, { preserveState: true, replace: true });
}

function open(record, action) {
    selected.value = record;
    decision.reset();
    decision.clearErrors();
    decision.decision = action;
    editor.value.showModal();
}

function save() {
    decision.post(selected.value.url, { preserveScroll: true, onSuccess: () => editor.value.close() });
}

function remove(record) {
    if (window.confirm('Delete this wish and its votes?')) removal.delete(record.removeUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <h1>{{ title }}</h1>
        <AdminSupportNav :urls="urls" :current="current" />
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <form class="settings-form" @submit.prevent="search">
                <label v-if="isWish">Title<input v-model.trim="filters.search" type="search" maxlength="150"></label>
                <div class="form-grid">
                    <label>Status<select v-model="filters.status" aria-label="Status" @change="search"><option value="all">All statuses</option><option v-for="(label, value) in statuses" :key="value" :value="value">{{ label }}</option></select></label>
                    <label v-if="isWish">Sort by<select v-model="filters.sort" aria-label="Sort by" @change="search"><option value="votes">Most votes</option><option value="newest">Newest first</option></select></label>
                </div>
                <button v-if="isWish" class="button secondary">Search wishes</button>
            </form>
            <div v-if="records.data.length" class="decision-list">
                <article v-for="item in records.data" :key="item.id" class="decision-row">
                    <img v-if="item.poster" class="wish-poster" :src="item.poster" alt="" loading="lazy">
                    <div class="decision-content">
                        <h2>{{ item.title }}<template v-if="item.year"> · {{ item.year }}</template></h2>
                        <p v-if="item.note" class="note">{{ item.note }}</p>
                        <p v-if="item.answer" class="muted note">{{ item.answer }}</p>
                        <p class="muted">
                            <template v-if="isWish">{{ item.who || 'Former member' }} · {{ item.votes }} {{ item.votes === 1 ? 'vote' : 'votes' }}</template>
                            <template v-else>{{ item.ends ? 'Access ends ' + item.ends : 'No end date' }}</template>
                            <template v-if="item.time"> · {{ item.time }}</template>
                        </p>
                        <Link v-if="item.memberUrl" class="text-link" :href="item.memberUrl">View member</Link>
                    </div>
                    <div class="row-actions">
                        <span class="pill" :class="{ good: ['added', 'approved'].includes(item.status) }">{{ item.label }}</span>
                        <template v-if="['open', 'pending'].includes(item.status)">
                            <button type="button" class="button primary" @click="open(item, isWish ? 'added' : 'approved')">{{ isWish ? 'Mark as added' : 'Approve' }}</button>
                            <button type="button" class="button secondary" @click="open(item, 'declined')">Decline</button>
                        </template>
                        <button v-if="item.removeUrl" type="button" class="button secondary" :disabled="removal.processing" @click="remove(item)">Delete</button>
                    </div>
                </article>
            </div>
            <p v-else class="muted decision-list">{{ isWish ? 'No matching wishes.' : 'No matching extension requests.' }}</p>
            <PortalPagination :records="records" :label="isWish ? 'Wish pages' : 'Extension request pages'" />
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="decision-heading">
            <form @submit.prevent="save">
                <h2 id="decision-heading">{{ actionLabel }}</h2>
                <p v-if="selected">{{ selected.title }}</p>
                <label v-if="approving">Days to add<input v-model.number="decision.days" type="number" min="1" max="3650" required></label>
                <label v-else>{{ isWish ? 'Message to voters (optional)' : 'Reason for declining (optional)' }}<textarea v-model.trim="decision.answer" rows="3" :maxlength="isWish ? 500 : 1000"></textarea></label>
                <ul v-if="decision.hasErrors" class="errors" role="alert"><li v-for="(error, name) in decision.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="editor.close()">Cancel</button>
                    <button class="button primary" :disabled="decision.processing">Save decision</button>
                </div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.wish-poster { width: 3rem; aspect-ratio: 2 / 3; object-fit: cover; border-radius: .35rem; }
.decision-list { margin-top: 1.15rem; }
.decision-row { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .75rem 1rem; padding: 1rem 0; border-top: 1px solid var(--line); }
.decision-content { min-width: 0; overflow-wrap: anywhere; }
.decision-content h2 { font-size: 1rem; margin-bottom: .35rem; }
.decision-content p { margin: .25rem 0; }
.note { white-space: pre-wrap; }
</style>
