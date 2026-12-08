<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, records: Object,
    sections: Array, saveUrl: String, colors: Array, filters: Object, servers: Array, bundles: Array, presetUrl: String });
const page = usePage();
const isGroup = computed(() => props.current === 'member-groups');
const isStep = computed(() => props.current === 'wizard');
const title = computed(() => props.sections.find(section => section.page === props.current).label);
const noun = computed(() => isGroup.value ? 'group' : isStep.value ? 'step' : 'bundle');
const filters = reactive({ ...props.filters });
const selected = ref(null);
const editor = ref(null);
const presetEditor = ref(null);
const baseForm = useForm({ name: '' });
const groupForm = useForm({ name: '', color: 'gray', no_end: false, max_streams: null, request_limit: null, seerr_access: '' });
const palette = {
    gray: { label: 'Grey', swatch: 'var(--quiet)' },
    primary: { label: 'Site accent', swatch: 'var(--accent)' },
    success: { label: 'Green', swatch: '#75c96f' },
    warning: { label: 'Amber', swatch: '#f0b955' },
    danger: { label: 'Red', swatch: '#ec817b' },
    info: { label: 'Blue', swatch: '#78aef2' },
};
const stepForm = useForm({ title: '', phase: 'after', media_server_id: '', wizard_bundle_id: '', body: '', button_label: '', button_url: '' });
const form = computed(() => isGroup.value ? groupForm : isStep.value ? stepForm : baseForm);
const tools = useForm({});
const preset = useForm({ server: '', bundle: '' });
const move = useForm({ direction: '' });

watch(() => props.filters, value => Object.assign(filters, value));

function filter() {
    router.get(props.sections.find(section => section.page === 'wizard').url, filters, { preserveState: true, replace: true });
}

function edit(record = null) {
    selected.value = record;
    form.value.resetAndClearErrors();
    if (record) {
        for (const key of Object.keys(form.value.data())) {
            form.value[key] = record[key] ?? (key === 'seerr_access' || typeof form.value[key] === 'string' ? '' : null);
        }
    } else if (isStep.value) {
        stepForm.phase = filters.phase || 'after';
        stepForm.media_server_id = filters.server || '';
        stepForm.wizard_bundle_id = filters.bundle || '';
    }
    editor.value.showModal();
}

function save() {
    if (isGroup.value && selected.value && !window.confirm(`Save rules for ${groupForm.name}? Group rules will be reapplied to its members; existing request overrides remain.`)) return;
    form.value.post(selected.value?.url ?? props.saveUrl, { preserveScroll: true, onSuccess: () => editor.value.close() });
}

function remove(record) {
    const prompt = isGroup.value ? 'Delete this group? Previously saved member settings are not automatically reverted.' : !isStep.value ? 'Delete this bundle and all its guide steps?' : 'Delete this '+noun.value+'?';
    if (window.confirm(prompt)) tools.delete(record.url, { preserveScroll: true });
}

function changeOrder(record, direction) {
    move.direction = direction;
    move.post(record.moveUrl, { preserveScroll: true });
}

function choosePreset() {
    preset.resetAndClearErrors();
    preset.server = filters.server || '';
    preset.bundle = filters.bundle || '';
    presetEditor.value.showModal();
}
</script>

<template>
    <AppShell :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>{{ title }}</h1>
            <div class="row-actions">
                <button v-if="presetUrl && servers.length" type="button" class="button secondary" @click="choosePreset">Add ready-made steps</button>
                <button type="button" class="button primary" @click="edit()">New {{ noun }}</button>
            </div>
        </header>
        <nav class="row-actions" aria-label="Onboarding administration">
            <Link v-for="section in sections" :key="section.page" :href="section.url" class="button" :class="current === section.page ? 'primary' : 'secondary'" :aria-current="current === section.page ? 'page' : undefined">{{ section.label }}</Link>
        </nav>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <form v-if="isStep" class="settings-form" @submit.prevent="filter">
                <div class="form-grid">
                    <label>Title<input v-model.trim="filters.search" type="search" maxlength="120"></label>
                    <label>When<select v-model="filters.phase" aria-label="Filter by phase" @change="filter"><option value="">All phases</option><option value="before">Before joining</option><option value="after">After joining</option></select></label>
                    <label>Media server<select v-model="filters.server" aria-label="Filter by server" @change="filter"><option value="">Any server</option><option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                    <label>Guide bundle<select v-model="filters.bundle" aria-label="Filter by bundle" @change="filter"><option value="">Any bundle</option><option v-for="bundle in bundles" :key="bundle.id" :value="bundle.id">{{ bundle.name }}</option></select></label>
                </div>
                <button class="button secondary">Search steps</button>
            </form>
            <p v-if="!records.data.length" class="muted">No matching {{ noun }}s.</p>
            <article v-for="record in records.data" :key="record.id" class="onboarding-row">
                <div class="entry">
                    <h2><span v-if="isGroup && palette[record.color]" class="colour-swatch"
                        :style="{ background: palette[record.color].swatch }" :aria-label="palette[record.color].label" role="img"></span>{{ record.title ?? record.name }}</h2>
                    <template v-if="isGroup">
                        <p class="muted">{{ record.users_count }} members<template v-if="record.no_end"> · Access never ends</template></p>
                        <p v-if="record.max_streams !== null || record.request_limit !== null" class="muted">
                            <template v-if="record.max_streams !== null">{{ record.max_streams }} simultaneous streams</template>
                            <template v-if="record.max_streams !== null && record.request_limit !== null"> · </template>
                            <template v-if="record.request_limit !== null">{{ record.request_limit }} requests per week</template>
                        </p>
                        <p class="muted">Request permission: {{ record.seerr_access === null ? 'Member setting' : record.seerr_access ? 'Allowed' : 'Not allowed' }}</p>
                        <Link :href="record.membersUrl" class="text-link">View group members</Link>
                    </template>
                    <p v-else-if="isStep" class="muted">{{ record.phase === 'before' ? 'Before joining' : 'After joining' }} · {{ record.server ?? 'All servers' }} · {{ record.bundle ?? 'Standard steps' }}</p>
                    <template v-else>
                        <p class="muted">{{ record.steps_count }} guide steps</p>
                        <Link :href="record.stepsUrl" class="text-link">View bundle steps</Link>
                    </template>
                </div>
                <div class="row-actions">
                    <template v-if="record.moveUrl">
                        <button type="button" class="button secondary" :disabled="move.processing" @click="changeOrder(record, 'up')">Move up</button>
                        <button type="button" class="button secondary" :disabled="move.processing" @click="changeOrder(record, 'down')">Move down</button>
                    </template>
                    <button type="button" class="button secondary" @click="edit(record)">Edit</button>
                    <button type="button" class="button secondary" :disabled="tools.processing" @click="remove(record)">Delete</button>
                </div>
            </article>
            <PortalPagination :records="records" :label="title + ' pages'" />
        </section>
        <dialog ref="editor" class="surface editor onboarding-editor" aria-labelledby="onboarding-heading">
            <form @submit.prevent="save">
                <h2 id="onboarding-heading">{{ selected ? 'Edit' : 'New' }} {{ noun }}</h2>
                <template v-if="isStep">
                    <label>Title<input v-model.trim="stepForm.title" maxlength="120" required></label>
                    <div class="form-grid">
                        <label>When<select v-model="stepForm.phase" aria-label="When" required><option value="before">Before joining</option><option value="after">After joining</option></select></label>
                        <label>Media server<select v-model="stepForm.media_server_id" aria-label="Media server"><option value="">All servers</option><option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                        <label>Guide bundle<select v-model="stepForm.wizard_bundle_id" aria-label="Guide bundle"><option value="">Standard steps</option><option v-for="bundle in bundles" :key="bundle.id" :value="bundle.id">{{ bundle.name }}</option></select></label>
                    </div>
                    <label>Text (Markdown)<textarea v-model="stepForm.body" maxlength="5000" rows="6"></textarea></label>
                    <div class="form-grid">
                        <label>Button label (optional)<input v-model.trim="stepForm.button_label" maxlength="60"></label>
                        <label>Button URL<input v-model.trim="stepForm.button_url" type="url" maxlength="500" :required="Boolean(stepForm.button_label)"></label>
                    </div>
                </template>
                <template v-else>
                    <label>Name<input v-model.trim="form.name" maxlength="60" required></label>
                    <template v-if="isGroup">
                        <fieldset class="colour-options">
                            <legend>Group colour</legend>
                            <label v-for="color in colors" :key="color" class="colour-option">
                                <input v-model="groupForm.color" type="radio" name="group-colour" :value="color">
                                <span class="colour-swatch" :style="{ background: palette[color].swatch }" aria-hidden="true"></span>
                                <span>{{ palette[color].label }}</span>
                            </label>
                        </fieldset>
                        <label class="checkbox-label"><input v-model="groupForm.no_end" type="checkbox"> Access never ends</label>
                        <div class="form-grid">
                            <label>Simultaneous streams<input v-model.number="groupForm.max_streams" type="number" min="1" max="50"></label>
                            <label>Requests per week<input v-model.number="groupForm.request_limit" type="number" min="0" max="1000"></label>
                        </div>
                        <label>Allow requests<select v-model="groupForm.seerr_access" aria-label="Allow requests"><option value="">Use the member’s setting</option><option :value="true">Yes</option><option :value="false">No</option></select></label>
                        <p class="muted">Leave a rule empty to retain the member’s current setting. For several groups, the highest numeric limit and any positive permission win. Individual request overrides take precedence.</p>
                        <section class="group-review" aria-label="Proposed group rules">
                            <strong>Review group rules</strong>
                            <span>Access end: {{ groupForm.no_end ? 'Remove expiry' : 'Keep member setting' }}</span>
                            <span>Streams: {{ groupForm.max_streams === null || groupForm.max_streams === '' ? 'Keep member setting' : groupForm.max_streams }}</span>
                            <span>Weekly quota: {{ groupForm.request_limit === null || groupForm.request_limit === '' ? 'Keep member setting' : groupForm.request_limit }}</span>
                            <span>Requests: {{ groupForm.seerr_access === true ? 'Allow' : groupForm.seerr_access === false ? 'Deny' : 'Keep member setting' }}</span>
                            <small v-if="selected" class="muted">{{ selected.users_count }} linked members at the last page load. Saving reapplies group rules; removing a rule does not restore prior values. Other groups may supply a more generous default.</small>
                        </section>
                    </template>
                </template>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="editor.close()">Cancel</button><button class="button primary" :disabled="form.processing">Save {{ noun }}</button></div>
            </form>
        </dialog>
        <dialog v-if="presetUrl" ref="presetEditor" class="surface editor" aria-labelledby="preset-heading">
            <form @submit.prevent="preset.post(presetUrl, { preserveScroll: true, onSuccess: () => presetEditor.close() })">
                <h2 id="preset-heading">Add ready-made steps</h2>
                <label>Media server<select v-model="preset.server" aria-label="Media server" required><option value="" disabled>Choose a server</option><option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                <label>Guide bundle<select v-model="preset.bundle" aria-label="Guide bundle"><option value="">Standard steps</option><option v-for="bundle in bundles" :key="bundle.id" :value="bundle.id">{{ bundle.name }}</option></select></label>
                <ul v-if="preset.hasErrors" class="errors" role="alert"><li v-for="(error, name) in preset.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="presetEditor.close()">Cancel</button><button class="button primary" :disabled="preset.processing">Add steps</button></div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.group-review { display: grid; gap: .4rem; border: 1px solid var(--line); border-radius: .65rem; padding: .8rem; overflow-wrap: anywhere; }
.onboarding-row { display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: .75rem 1rem; padding: 1rem 0; border-top: 1px solid var(--line); }
.entry { min-width: 0; overflow-wrap: anywhere; }
.entry h2 { font-size: 1rem; margin-bottom: .35rem; }
.entry p { margin: .25rem 0; }
.settings-form { margin-bottom: 1rem; }
.onboarding-editor { width: min(100% - 1.6rem, 42rem); }
.colour-options { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 8.5rem), 1fr)); gap: .5rem; border: 0; margin: 0; padding: 0; }
.colour-options legend { margin-bottom: .5rem; font-weight: 650; }
.onboarding-editor .colour-option:not(.library-list label), .onboarding-editor .checkbox-label:not(.library-list label) { display: flex; align-items: center; gap: .55rem; }
.colour-option { margin: 0; padding: .5rem; border: 1px solid var(--line); border-radius: .55rem; cursor: pointer; }
.colour-option:has(input:checked) { border-color: var(--accent); background: color-mix(in srgb, var(--accent) 10%, var(--panel)); }
.colour-option input { width: auto; margin: 0; accent-color: var(--accent); }
.colour-swatch { display: inline-block; flex: none; width: .9rem; height: .9rem; border-radius: 50%; border: 1px solid var(--line); }
</style>
