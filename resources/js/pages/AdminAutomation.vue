<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Activity, CalendarClock, Plug, Plus, Search, Upload, Workflow } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import Stat from '../components/admin/Stat.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { filterWorkflows } from '../support/automationOverview.js';
import { RUN_STATUSES, excerpt, runStatus, triggerLabel, when } from '../support/automation.js';
import { dateTime } from '../support/format.js';
import { t, tc } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, filters: Object, stats: Object,
    workflows: Array, runs: Object, upcoming: Array, integrations: Array, templates: Object,
});

const workflowTerm = ref('');
const workflowState = ref('all');
const filteredWorkflows = computed(() => filterWorkflows(props.workflows, workflowState.value, workflowTerm.value));
const term = ref(props.filters.q ?? '');
function filter(extra = {}) {
    const query = { status: props.filters.status || undefined, workflow: props.filters.workflow || undefined, q: term.value || undefined, ...extra };
    router.get(props.urls.workflows, query, { preserveState: true, preserveScroll: true, only: ['filters', 'runs'] });
}

const creating = ref(false);
const form = useForm({ name: '', template: '' });
const templateSearch = ref('');
const templateCategory = ref('');
const categories = computed(() => [...new Set((props.templates ?? []).map(tpl => tpl.category))]);
const filteredTemplates = computed(() => {
    const query = templateSearch.value.trim().toLowerCase();
    return (props.templates ?? []).filter(tpl => (!templateCategory.value || tpl.category === templateCategory.value)
        && (!query || [t(tpl.name), t(tpl.description), t(tpl.category), ...tpl.steps.map(step => t(step.label))].join(' ').toLowerCase().includes(query)));
});
const selectedTemplate = computed(() => (props.templates ?? []).find(tpl => tpl.key === form.template));
function chooseTemplate(key) {
    const previous = selectedTemplate.value;
    const next = (props.templates ?? []).find(tpl => tpl.key === key);
    if (next && !next.allowed) return;
    if (!form.name.trim() || (previous && form.name === t(previous.name))) form.name = next ? t(next.name) : '';
    form.template = key;
    form.clearErrors();
}
function create() {
    if (selectedTemplate.value && !selectedTemplate.value.allowed) return;
    form.post(props.urls.create, { onSuccess: () => { creating.value = false; } });
}

const importer = useForm({ file: null });
const fileInput = ref(null);
function upload(event) {
    importer.file = event.target.files[0] ?? null;
    if (importer.file) importer.post(props.urls.import, { forceFormData: true, onFinish: () => { event.target.value = ''; } });
}
const integrationStatus = { ok: ['Working', 'ok'], fail: ['Not answering', 'fail'], off: ['Off', 'off'] };
</script>

<template>
    <AppShell :title="t('Automation')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Automation')" :title="t('Automation Control Center')" :description="t('Let Clubarr act on its own when something happens, on a schedule, or when a membership nears its end.')">
                <button type="button" class="cx-btn" :disabled="importer.processing" @click="fileInput.click()"><Upload :size="16" aria-hidden="true" /> {{ t('Import') }}</button>
                <input ref="fileInput" type="file" accept=".json,application/json" class="sr-only" tabindex="-1" :aria-label="t('Import a workflow file')" @change="upload">
                <button type="button" class="cx-btn is-primary" @click="creating = true"><Plus :size="16" aria-hidden="true" /> {{ t('New workflow') }}</button>
            </PageHeader>
            <Notice />
            <p v-if="importer.errors.file || form.errors.name" class="cx-notice is-fail" role="alert">{{ importer.errors.file ?? form.errors.name }}</p>

            <section class="auto-overview" aria-labelledby="auto-overview-title">
                <div class="auto-heading"><div><span class="cx-eyebrow">{{ t('Automation') }}</span><h2 id="auto-overview-title">{{ t('Operational overview') }}</h2></div><span class="cx-hint">{{ t('Recorded activity · real runs only') }}</span></div>
            <div class="cx-stats auto-stats">
                <Stat :label="t('Active workflows')" :value="stats.active" :icon="Workflow" />
                <Stat :label="t('Inactive workflows')" :value="stats.inactive" />
                <Stat :label="t('Runs in 7 days')" :value="stats.runs" :icon="Activity" />
                <Stat :label="t('Success rate')" :value="stats.successRate === null ? '—' : `${stats.successRate}%`" :detail="t(':count succeeded', { count: stats.succeeded })" />
                <Stat :label="t('Failed')" :value="stats.failed" :tone="stats.failed ? 'fail' : undefined" />
                <Stat :label="t('Waiting for approval')" :value="stats.approvals" :tone="stats.approvals ? 'warn' : undefined"
                    :href="stats.approvals ? `${urls.workflows}?status=awaiting_approval` : undefined" :detail="stats.approvals ? t('Review them') : tc(':count run in progress|:count runs in progress', stats.waiting)" />
            </div>

            <div class="auto-open">
                <Link v-for="status in ['queued', 'running', 'waiting', 'awaiting_approval']" :key="status" :href="`${urls.workflows}?status=${status}#automation-runs`" class="auto-open-card">
                    <StatusBadge :status="runStatus(status)[1]" :label="t(runStatus(status)[0])" />
                    <strong>{{ stats.open[status] }}</strong>
                    <span class="cx-hint">{{ t('View runs') }}</span>
                </Link>
            </div>
            </section>

            <Panel :title="t('Your workflows')" :icon="Workflow">
                <div v-if="workflows.length" class="auto-directory">
                    <div class="auto-directory-filters">
                        <input v-model.trim="workflowTerm" type="search" maxlength="80" :placeholder="t('Search workflows')" :aria-label="t('Search workflows')">
                        <select v-model="workflowState" :aria-label="t('Filter workflows')">
                            <option value="all">{{ t('All workflows') }}</option>
                            <option value="active">{{ t('Active workflows') }}</option>
                            <option value="inactive">{{ t('Inactive workflows') }}</option>
                            <option value="failed">{{ t('Workflows with failures') }}</option>
                        </select>
                    </div>
                    <p class="cx-hint" role="status">{{ t(':shown of :total workflows', { shown: filteredWorkflows.length, total: workflows.length }) }}</p>
                </div>
                <div v-if="filteredWorkflows.length" class="auto-workflow-grid">
                    <article v-for="w in filteredWorkflows" :key="w.id" class="auto-workflow-card">
                        <div class="cx-list-main">
                            <strong><Link class="cx-link" :href="w.url">{{ w.name }}</Link></strong>
                            <span>{{ t(w.trigger) }}<template v-if="w.description"> · {{ w.description }}</template></span>
                            <small>{{ w.lastRunAt ? t('Last run :time', { time: when(w.lastRunAt) }) : t('Never run') }}</small>
                        </div>
                        <span v-if="w.failed" class="cx-status is-fail">{{ t(':count failed', { count: w.failed }) }}</span>
                        <StatusBadge :status="w.enabled ? 'ok' : 'off'" :label="w.enabled ? t('On') : t('Off')" />
                        <div class="auto-card-actions">
                            <Link class="cx-btn" :href="w.url">{{ t('Open') }}<span class="sr-only"> {{ w.name }}</span></Link>
                            <Link class="cx-btn" :href="`${urls.workflows}?workflow=${w.id}#automation-runs`">{{ t('View runs') }}</Link>
                        </div>
                    </article>
                </div>
                <EmptyState v-else-if="workflows.length" :title="t('No matching workflows')" :text="t('Change the search or filter.')" />
                <EmptyState v-else :icon="Workflow" :title="t('No workflows yet')" :text="t('Start from a template or a blank canvas.')">
                    <button type="button" class="cx-btn is-primary" @click="creating = true"><Plus :size="16" aria-hidden="true" /> {{ t('New workflow') }}</button>
                </EmptyState>
            </Panel>

            <Panel id="automation-runs" :title="t('Runs')" :icon="Activity" flush>
                <template #actions>
                    <form class="cx-filters" role="search" @submit.prevent="filter()">
                        <input v-model.trim="term" type="search" maxlength="80" :placeholder="t('Workflow or member')" :aria-label="t('Search runs')">
                        <select :value="filters.status ?? ''" :aria-label="t('Status')" @change="filter({ status: $event.target.value || undefined })">
                            <option value="">{{ t('All statuses') }}</option>
                            <option v-for="s in RUN_STATUSES" :key="s" :value="s">{{ t(runStatus(s)[0]) }}</option>
                        </select>
                        <select :value="filters.workflow ?? ''" :aria-label="t('Workflow')" @change="filter({ workflow: $event.target.value || undefined })">
                            <option value="">{{ t('All workflows') }}</option>
                            <option v-for="w in workflows" :key="w.id" :value="w.id">{{ w.name }}</option>
                        </select>
                        <button class="cx-btn"><Search :size="15" aria-hidden="true" /> {{ t('Search') }}</button>
                    </form>
                </template>
                <template v-if="runs.data.length">
                    <div class="cx-run-table cx-table-wrap">
                        <table>
                            <thead><tr><th scope="col">{{ t('Status') }}</th><th scope="col">{{ t('Workflow') }}</th><th scope="col">{{ t('Subject') }}</th><th scope="col">{{ t('Started by') }}</th>
                                <th scope="col">{{ t('Started') }}</th><th scope="col">{{ t('Finished or next try') }}</th><th scope="col">{{ t('Error') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="r in runs.data" :key="r.id">
                                    <td><StatusBadge :status="runStatus(r.status)[1]" :label="t(runStatus(r.status)[0])" /></td>
                                    <th scope="row" style="text-transform: none; letter-spacing: 0; font-size: inherit; position: static; background: none; white-space: normal">
                                        <Link class="cx-link" :href="r.url">{{ r.workflow }} <span class="cx-hint">#{{ r.id }}</span></Link>
                                    </th>
                                    <td>{{ r.subject ?? '—' }}</td>
                                    <td>{{ t(triggerLabel(r.trigger)) }}</td>
                                    <td :title="dateTime(r.createdAt)">{{ when(r.createdAt) }}</td>
                                    <td :title="dateTime(r.finishedAt ?? r.resumeAt)">{{ when(r.finishedAt ?? r.resumeAt) }}</td>
                                    <td class="cx-hint">{{ excerpt(r.error) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="cx-run-cards">
                        <Link v-for="r in runs.data" :key="r.id" class="cx-run-card" :href="r.url">
                            <span><StatusBadge :status="runStatus(r.status)[1]" :label="t(runStatus(r.status)[0])" /></span>
                            <strong>{{ r.workflow }} <span class="cx-hint">#{{ r.id }}</span></strong>
                            <span class="cx-hint">{{ r.subject ?? t(r.trigger) }} · {{ when(r.finishedAt ?? r.resumeAt ?? r.createdAt) }}</span>
                            <span v-if="r.error" class="cx-hint">{{ excerpt(r.error) }}</span>
                        </Link>
                    </div>
                </template>
                <EmptyState v-else :icon="Activity" :title="t('No runs found')" :text="t('Runs show up here when a workflow starts.')" />
                <template v-if="runs.last_page > 1" #footer>
                    <nav class="cx-actions" :aria-label="t('Run pages')">
                        <Link v-if="runs.prev_page_url" class="cx-btn" :href="runs.prev_page_url" preserve-scroll>{{ t('Previous') }}</Link>
                        <span>{{ t('Page :page of :last', { page: runs.current_page, last: runs.last_page }) }}</span>
                        <Link v-if="runs.next_page_url" class="cx-btn" :href="runs.next_page_url" preserve-scroll>{{ t('Next') }}</Link>
                    </nav>
                </template>
            </Panel>

            <div class="cx-grid cx-grid-2 auto-secondary">
                <Panel :title="t('Coming up')" :icon="CalendarClock" flush>
                    <ul v-if="upcoming.length" class="cx-list">
                        <li v-for="(u, i) in upcoming" :key="i">
                            <div class="cx-list-main">
                                <strong><Link class="cx-link" :href="u.url">{{ u.workflow }}</Link></strong>
                                <span>{{ u.kind === 'schedule' ? t('Scheduled start') : t('Delayed run continues') }}</span>
                            </div>
                            <span class="cx-list-aside" :title="dateTime(u.at)">{{ when(u.at) }}<br>{{ dateTime(u.at) }}</span>
                        </li>
                    </ul>
                    <EmptyState v-else :icon="CalendarClock" :title="t('Nothing is planned')" />
                </Panel>

                <Panel :title="t('Media servers')" :icon="Plug" :description="t('What each server lets a workflow do.')" flush>
                    <ul v-if="integrations.length" class="cx-list">
                        <li v-for="s in integrations" :key="s.id" style="align-items: flex-start">
                            <div class="cx-list-main">
                                <strong>{{ s.name }}</strong>
                                <span>{{ s.type }} · {{ s.checkedAt ? t('Checked :time', { time: when(s.checkedAt) }) : t('Not checked yet') }}</span>
                                <ul class="cx-chips" :aria-label="t('Capabilities of :name', { name: s.name })" style="margin-top: .4rem">
                                    <li v-for="c in s.capabilities" :key="c" class="cx-chip">{{ t(c) }}</li>
                                </ul>
                            </div>
                            <StatusBadge :status="integrationStatus[s.status]?.[1] ?? 'off'" :label="t(integrationStatus[s.status]?.[0] ?? 'Off')" />
                        </li>
                    </ul>
                    <EmptyState v-else :icon="Plug" :title="t('No media servers')" />
                </Panel>
            </div>

            <ConfirmDialog :open="creating" :busy="form.processing" :title="t('New workflow')" :confirm-label="t('Create')" :cancel-label="t('Cancel')" @close="creating = false" @confirm="create">
                <label class="cx-field">{{ t('Name') }}
                    <input v-model.trim="form.name" type="text" maxlength="120" required autocomplete="off">
                    <small v-if="form.errors.name" class="cx-error" role="alert">{{ form.errors.name }}</small>
                </label>
                <fieldset class="auto-template-library">
                    <legend class="cx-field">{{ t('Start from') }}</legend>
                    <p class="cx-hint">{{ t('Templates are installed as disabled drafts. Review, test and enable them in the builder.') }}</p>
                    <div class="auto-directory-filters">
                        <input v-model.trim="templateSearch" type="search" maxlength="80" :placeholder="t('Search templates')" :aria-label="t('Search templates')">
                        <select v-model="templateCategory" :aria-label="t('Template category')">
                            <option value="">{{ t('All categories') }}</option>
                            <option v-for="category in categories" :key="category" :value="category">{{ t(category) }}</option>
                        </select>
                    </div>
                    <label class="cx-run-card auto-template-card">
                        <input :checked="!form.template" type="radio" name="template" value="" @change="chooseTemplate('')">
                        <span><strong>{{ t('Blank workflow') }}</strong><br><span class="cx-hint">{{ t('Build it yourself on an empty canvas.') }}</span></span>
                    </label>
                    <label v-for="tpl in filteredTemplates" :key="tpl.key" class="cx-run-card auto-template-card" :class="{ 'is-restricted': !tpl.allowed }">
                        <input :checked="form.template === tpl.key" type="radio" name="template" :value="tpl.key" :disabled="!tpl.allowed" @change="chooseTemplate(tpl.key)">
                        <span class="auto-template-body">
                            <span class="cx-hint">{{ t(tpl.category) }}</span>
                            <strong>{{ t(tpl.name) }}</strong>
                            <span class="cx-hint">{{ t(tpl.description) }}</span>
                            <span class="auto-template-steps">
                                <span v-for="(step, i) in tpl.steps" :key="i">{{ i + 1 }}. {{ t(step.label) }}</span>
                            </span>
                            <span v-if="tpl.approval" class="cx-hint">{{ t('Requires approval') }}</span>
                            <span v-if="tpl.setup.length" class="cx-hint">{{ t('Configure before enabling: :fields', { fields: tpl.setup.map(field => t(field)).join(', ') }) }}</span>
                            <span v-if="!tpl.allowed" class="cx-hint">{{ t('Your role cannot install this template.') }}</span>
                        </span>
                    </label>
                    <p v-if="!filteredTemplates.length" class="cx-hint" role="status">{{ t('No matching templates') }}</p>
                    <p v-if="selectedTemplate" class="cx-hint" role="status">{{ t('Selected template: :name', { name: t(selectedTemplate.name) }) }}</p>
                    <p v-if="form.errors.template || form.errors.graph" class="cx-error" role="alert">{{ form.errors.template ?? form.errors.graph }}</p>
                </fieldset>
            </ConfirmDialog>
        </div>
    </AppShell>
</template>

<style scoped>
.cx-auto { display: grid; gap: 1.25rem; min-width: 0; }
.auto-overview { display: grid; gap: .85rem; padding: clamp(.85rem, 2vw, 1.3rem); background: var(--cx-surface); border: 1px solid var(--cx-line); border-radius: .9rem; }
.auto-heading { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .5rem; }
.auto-heading h2 { margin: .2rem 0 0; font-size: 1.25rem; }
.auto-stats { grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: .65rem; }
.auto-open, .auto-workflow-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem; min-width: 0; }
.auto-open-card, .auto-workflow-card { display: grid; gap: .55rem; min-width: 0; justify-items: start; padding: .8rem; border: 1px solid var(--cx-line); border-radius: .7rem; background: var(--cx-surface-2); color: var(--cx-text); text-decoration: none; overflow-wrap: anywhere; }
.auto-open-card strong { font-size: 1.65rem; font-variant-numeric: tabular-nums; }
.auto-open-card:hover { border-color: var(--cx-accent); }
.auto-directory { display: grid; gap: .45rem; margin-bottom: .85rem; }
.auto-directory p { margin: 0; }
.auto-directory-filters, .auto-card-actions { display: flex; flex-wrap: wrap; gap: .5rem; min-width: 0; }
.auto-directory-filters input { flex: 1 1 12rem; min-width: 0; }
.auto-directory-filters select, .auto-directory-filters input, .auto-card-actions .cx-btn { min-height: 44px; max-width: 100%; }
.auto-workflow-card :deep(.cx-list-main) { min-width: 0; overflow-wrap: anywhere; }
.auto-card-actions { margin-top: auto; }
.auto-secondary :deep(.cx-list > li) { flex-wrap: wrap; }
.auto-template-library { border: 0; padding: 0; margin: 1rem 0 0; display: grid; gap: .6rem; min-width: 0; }
.auto-template-card { grid-template-columns: auto minmax(0, 1fr); align-items: start; cursor: pointer; min-width: 0; }
.auto-template-card.is-restricted { cursor: not-allowed; }
.auto-template-card input { margin-top: .35rem; }
.auto-template-body { display: grid; gap: .3rem; min-width: 0; overflow-wrap: anywhere; }
.auto-template-steps { display: flex; flex-wrap: wrap; gap: .3rem; }
.auto-template-steps span { padding: .2rem .4rem; border: 1px solid var(--cx-line); border-radius: .35rem; font-size: .75rem; }
</style>
