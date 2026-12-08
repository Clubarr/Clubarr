<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { CalendarClock, CircleCheck, DatabaseBackup, Download, Eye, History, RotateCcw, ShieldCheck, Upload } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { bytes, dateTime, number, relative } from '../support/format.js';
import { t } from '../support/i18n.js';
import { backupMatches, previewGuard } from '../support/systemMaintenanceV2.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, supported: Boolean, canManage: Boolean, directory: String,
    backups: Array, schedule: Object, last: Object, next: String,
});
const page = usePage();
const kinds = { automatic: 'Scheduled', manual: 'Made by hand', 'before-update': 'Before an update', 'before-restore': 'Before a restore', other: 'Other' };
const frequencies = [['off', 'Off'], ['6h', 'Every 6 hours'], ['12h', 'Every 12 hours'], ['daily', 'Daily'], ['weekly', 'Weekly']];

const form = useForm({ ...props.schedule });
const busy = ref(false);
function backUpNow() {
    if (busy.value) return;
    router.post(props.urls.create, {}, { preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
}

async function postJson(url, body) {
    const response = await fetch(url, {
        method: 'POST', body,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken, ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || response.redirected) throw new Error(data.message ?? Object.values(data.errors ?? {})[0]?.[0] ?? 'That did not work. Try again.');
    return data;
}

// Verify: opens the copy read-only and checks it, nothing changes.
const checks = ref({});
async function verify(name) {
    if (checks.value[name]?.loading) return;
    checks.value[name] = { loading: true };
    try {
        checks.value[name] = { result: await postJson(props.urls.verify, JSON.stringify({ backup: name })) };
    } catch (error) {
        checks.value[name] = { error: error.message };
    }
}

// Restore: preview first (what would change), then confirm.
const restore = useForm({ source: 'automatic', backup: '', file: null, password: '', understood: false });
const preview = ref(null);
const previewError = ref('');
const previewing = ref(false);
const confirming = ref(false);
const guard = previewGuard();
const backupQuery = ref('');
const backupKind = ref('');
const shownBackups = computed(() => backupMatches(props.backups, backupQuery.value, backupKind.value));
watch(() => [restore.source, restore.backup, restore.file, restore.password], () => {
    guard.invalidate(); preview.value = null; previewError.value = ''; previewing.value = false; confirming.value = false;
}, { flush: 'sync' });
function choose(name) {
    restore.source = 'automatic';
    restore.backup = name;
    showPreview();
}
async function showPreview() {
    if (!canPreview.value || restore.processing) return;
    const token = guard.begin();
    preview.value = null;
    previewError.value = '';
    previewing.value = true;
    try {
        const body = new FormData();
        body.append('source', restore.source);
        if (restore.source === 'automatic') body.append('backup', restore.backup);
        else { body.append('file', restore.file); body.append('password', restore.password); }
        const result = await postJson(props.urls.preview, body);
        if (guard.current(token)) preview.value = result;
    } catch (error) {
        if (guard.current(token)) previewError.value = error.message;
    } finally {
        if (guard.current(token)) previewing.value = false;
    }
}
function doRestore() {
    if (!confirming.value || !preview.value?.ok || previewing.value || restore.processing || !canPreview.value) return;
    restore.understood = true;
    restore.post(props.urls.restore, { forceFormData: true, preserveScroll: true, onFinish: () => { confirming.value = false; } });
}
const canPreview = computed(() => (restore.source === 'automatic' ? !!restore.backup : !!restore.file && restore.password.length > 0));

// Download: an encrypted file with its own password.
const download = ref({ password: '', confirmation: '', error: '', busy: false });
async function downloadBackup() {
    const d = download.value;
    if (d.busy) return;
    d.busy = true;
    d.error = '';
    try {
        const response = await fetch(props.urls.download, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify({ password: d.password, password_confirmation: d.confirmation }),
        });
        if (!response.ok || response.redirected) {
            const error = response.ok ? {} : await response.json().catch(() => ({}));
            throw new Error(error.errors?.password?.[0] ?? 'Could not download the backup.');
        }
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = response.headers.get('Content-Disposition')?.match(/filename="?([^";]+)"?/)?.[1] ?? 'clubarr-backup.clubarr';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        d.password = d.confirmation = '';
    } catch (error) {
        d.error = error.message;
    } finally {
        d.busy = false;
    }
}
const changes = computed(() => (preview.value?.compare ?? []).filter(row => row.now !== row.backup));
</script>

<template>
    <AppShell title="Backups" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="System" title="Backups" description="Scheduled copies of the database, a second folder, checks that a copy can be used, and a preview before anything is restored.">
            <button v-if="supported && canManage" type="button" class="cx-btn is-primary" :disabled="busy" @click="backUpNow"><DatabaseBackup :size="16" /> {{ busy ? 'Backing up…' : 'Back up now' }}</button>
        </PageHeader>
        <Notice />

        <EmptyState v-if="!supported" :icon="DatabaseBackup" title="Backups here are for the built-in SQLite database"
            text="With PostgreSQL or MariaDB, back up the database with its own tools (pg_dump, mariadb-dump) and keep APP_KEY with it." />

        <template v-else>
            <div class="cx-stats">
                <div class="cx-stat">
                    <span class="cx-stat-label"><History :size="15" /> Last scheduled backup</span>
                    <strong class="cx-stat-value" style="font-size: 1.25rem">{{ last.at ? relative(new Date(last.at * 1000).toISOString()) : 'Not yet' }}</strong>
                    <span class="cx-stat-detail">{{ last.name ?? 'The scheduler makes the first one' }}</span>
                </div>
                <div class="cx-stat">
                    <span class="cx-stat-label"><CalendarClock :size="15" /> Next</span>
                    <strong class="cx-stat-value" style="font-size: 1.25rem">{{ next ? relative(next) : 'Off' }}</strong>
                    <span class="cx-stat-detail">{{ next ? dateTime(next) : 'Scheduled backups are off' }}</span>
                </div>
                <div class="cx-stat">
                    <span class="cx-stat-label"><DatabaseBackup :size="15" /> Copies kept</span>
                    <strong class="cx-stat-value" style="font-size: 1.25rem">{{ number(backups.length) }}</strong>
                    <span class="cx-stat-detail">{{ bytes(backups.reduce((s, b) => s + b.size, 0)) }} in {{ directory }}</span>
                </div>
                <div class="cx-stat">
                    <span class="cx-stat-label"><Upload :size="15" /> Second folder</span>
                    <strong class="cx-stat-value" style="font-size: 1.25rem">{{ schedule.mirror ? 'On' : 'Off' }}</strong>
                    <span class="cx-stat-detail">
                        <template v-if="!schedule.mirror">Copies stay in one place</template>
                        <template v-else-if="last.mirror === 'ok'">Last copy mirrored</template>
                        <template v-else-if="last.mirror && last.mirror !== 'off'"><span class="cx-error">{{ last.mirror }}</span></template>
                        <template v-else>Mirrors with the next backup</template>
                    </span>
                </div>
            </div>

            <div class="cx-grid cx-grid-main">
                <Panel title="History" :icon="History" flush>
                    <template #actions><form class="cx-filters" role="search" @submit.prevent><input v-model="backupQuery" type="search" maxlength="100" :aria-label="t('Search backups')" :placeholder="t('Search backups')"><select v-model="backupKind" :aria-label="t('Type')"><option value="">{{ t('All types') }}</option><option v-for="(label, kind) in kinds" :key="kind" :value="kind">{{ label }}</option></select></form></template>
                    <div v-if="shownBackups.length" class="cx-table-wrap">
                        <table>
                            <thead><tr><th scope="col">Backup</th><th scope="col">Kind</th><th scope="col" class="is-num">Size</th><th scope="col">Check</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                <tr v-for="backup in shownBackups" :key="backup.name">
                                    <td><span class="cx-mono">{{ backup.name }}</span><div class="cx-hint" :title="dateTime(backup.created_at)">{{ relative(backup.created_at) }}</div></td>
                                    <td>{{ kinds[backup.kind] ?? backup.kind }}</td>
                                    <td class="is-num">{{ bytes(backup.size) }}</td>
                                    <td>
                                        <span v-if="checks[backup.name]?.loading" role="status">Checking…</span>
                                        <span v-else-if="checks[backup.name]?.error" class="cx-error" role="alert">{{ checks[backup.name].error }}</span>
                                        <template v-else-if="checks[backup.name]?.result">
                                            <StatusBadge :status="checks[backup.name].result.ok ? 'ok' : 'fail'" :label="checks[backup.name].result.ok ? 'Usable' : 'Problem'" />
                                            <div class="cx-hint">
                                                {{ checks[backup.name].result.tables }} tables · {{ checks[backup.name].result.migrations }} migrations
                                                <template v-if="checks[backup.name].result.pending_migrations"> · {{ checks[backup.name].result.pending_migrations }} to run after restore</template>
                                            </div>
                                            <div v-for="problem in checks[backup.name].result.problems" :key="problem" class="cx-error">{{ problem }}</div>
                                        </template>
                                        <span v-else class="cx-hint">Not checked</span>
                                    </td>
                                    <td>
                                        <div class="cx-actions" style="flex-wrap: nowrap; justify-content: flex-end">
                                            <button type="button" class="cx-btn is-sm" :disabled="checks[backup.name]?.loading" @click="verify(backup.name)"><ShieldCheck :size="14" /> Verify</button>
                                            <button v-if="canManage" type="button" class="cx-btn is-sm" :disabled="restore.processing" @click="choose(backup.name)"><Eye :size="14" /> Restore…</button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <EmptyState v-else-if="backups.length" :icon="DatabaseBackup" :title="t('No matching backups')" />
                    <EmptyState v-else :icon="DatabaseBackup" title="No backups yet" text="Make one now, or wait for the schedule." />
                    <template #footer>Verify opens a copy read-only and checks its integrity, tables and migrations. Nothing is restored or changed.</template>
                </Panel>

                <Panel title="Schedule" :icon="CalendarClock">
                    <form class="cx-grid" @submit.prevent="form.post(urls.schedule, { preserveScroll: true })">
                        <fieldset class="cx-grid" style="border: 0; padding: 0; margin: 0" :disabled="!canManage">
                            <label class="cx-field">How often
                                <select v-model="form.frequency"><option v-for="[value, label] in frequencies" :key="value" :value="value">{{ label }}</option></select>
                            </label>
                            <label v-if="['daily', 'weekly'].includes(form.frequency)" class="cx-field">At
                                <input v-model="form.time" type="time" required>
                                <small>Server time. The scheduler looks every ten minutes.</small>
                            </label>
                            <label class="cx-field">Copies to keep
                                <input v-model.number="form.keep" type="number" min="1" max="90" required>
                                <small>Older scheduled copies are removed. Copies made before an update or restore are kept separately.</small>
                            </label>
                            <label class="cx-field">Second folder (optional)
                                <input v-model.trim="form.mirror" type="text" maxlength="255" placeholder="/backups" spellcheck="false">
                                <small>A folder outside the app, for example a mounted share or another disk in Unraid. Each scheduled copy is copied there too.</small>
                            </label>
                            <ul v-if="form.hasErrors" class="cx-error" role="alert"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul>
                            <div v-if="canManage"><button class="cx-btn is-primary" :disabled="form.processing">Save schedule</button></div>
                        </fieldset>
                    </form>
                </Panel>
            </div>

            <div v-if="canManage" class="cx-grid cx-grid-2">
                <Panel title="Restore" :icon="RotateCcw" description="See what would change before you restore">
                    <form class="cx-grid" @submit.prevent="showPreview">
                        <label class="cx-field">Source
                            <select v-model="restore.source" @change="restore.reset('file', 'backup', 'password'); preview = null; previewError = ''">
                                <option value="automatic">A backup on this server</option><option value="file">A downloaded backup file</option>
                            </select>
                        </label>
                        <label v-if="restore.source === 'automatic'" class="cx-field">Backup
                            <select v-model="restore.backup" required @change="preview = null">
                                <option value="">Choose a backup</option><option v-for="b in backups" :key="b.name" :value="b.name">{{ b.name }}</option>
                            </select>
                        </label>
                        <template v-else>
                            <label class="cx-field">Backup file <input type="file" accept=".clubarr" required @change="restore.file = $event.target.files[0] ?? null; preview = null"></label>
                            <label class="cx-field">Backup password <input v-model="restore.password" type="password" autocomplete="off" required maxlength="200"></label>
                        </template>
                        <div><button class="cx-btn" :disabled="!canPreview || previewing"><Eye :size="15" /> {{ previewing ? 'Reading the backup…' : 'Preview restore' }}</button></div>
                    </form>
                    <p v-if="previewError" class="cx-notice is-fail" role="alert" style="margin-top: 1rem">{{ previewError }}</p>
                    <div v-if="preview" class="cx-grid" style="margin-top: 1rem" aria-live="polite">
                        <div class="cx-notice" :class="preview.ok ? 'is-ok' : 'is-fail'">
                            <CircleCheck v-if="preview.ok" :size="17" aria-hidden="true" />
                            <div>
                                <strong>{{ preview.ok ? 'This backup can be restored.' : 'This backup has problems.' }}</strong>
                                <div class="cx-hint">
                                    {{ preview.tables }} tables · {{ preview.migrations }} migrations<template v-if="preview.version"> · from Clubarr {{ preview.version }}</template>
                                    <template v-if="preview.pending_migrations"> · {{ preview.pending_migrations }} migration(s) run after the restore</template>
                                </div>
                                <div v-for="problem in preview.problems" :key="problem" class="cx-error">{{ problem }}</div>
                                <div v-if="preview.other_installation" class="cx-hint">Made by another installation: its secrets are moved to this installation's key.</div>
                            </div>
                        </div>
                        <div class="cx-table-wrap">
                            <table>
                                <caption class="sr-only">Now and in the backup</caption>
                                <thead><tr><th scope="col">What</th><th scope="col" class="is-num">Now</th><th scope="col" class="is-num">In the backup</th></tr></thead>
                                <tbody>
                                    <tr v-for="row in preview.compare" :key="row.label">
                                        <th scope="row" style="position: static; background: none; text-transform: none; letter-spacing: 0; font-size: .84rem; color: var(--cx-text); font-weight: 500">{{ row.label }}</th>
                                        <td class="is-num">{{ number(row.now) }}</td>
                                        <td class="is-num"><strong v-if="row.now !== row.backup">{{ number(row.backup) }}</strong><template v-else>{{ number(row.backup) }}</template></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div><button type="button" class="cx-btn is-danger" :disabled="!preview.ok || restore.processing" @click="confirming = true"><RotateCcw :size="15" /> Restore this backup…</button></div>
                    </div>
                    <ul v-if="restore.hasErrors" class="cx-error" role="alert" style="margin-top: .8rem"><li v-for="(error, key) in restore.errors" :key="key">{{ error }}</li></ul>
                </Panel>

                <Panel title="Download an encrypted backup" :icon="Download" description="To keep somewhere else">
                    <form class="cx-grid" @submit.prevent="downloadBackup">
                        <p class="cx-hint">The file holds the database and the encryption key, protected by this password. Keep the file and the password apart; without the password nobody can read it, you neither.</p>
                        <label class="cx-field">Backup password <input v-model="download.password" type="password" autocomplete="new-password" required minlength="10" maxlength="200"></label>
                        <label class="cx-field">Repeat password <input v-model="download.confirmation" type="password" autocomplete="new-password" required minlength="10" maxlength="200"></label>
                        <p v-if="download.error" class="cx-error" role="alert">{{ download.error }}</p>
                        <div><button class="cx-btn is-primary" :disabled="download.busy"><Download :size="15" /> {{ download.busy ? 'Preparing…' : 'Download backup' }}</button></div>
                    </form>
                </Panel>
            </div>
        </template>

        <ConfirmDialog :open="confirming" danger :busy="restore.processing" title="Restore this backup?" confirm-label="Restore and sign everyone out"
            acknowledge="I understand that this replaces the database and signs everyone out." @close="!restore.processing && (confirming = false)" @confirm="doRestore">
            <p>The database is replaced by {{ restore.source === 'automatic' ? restore.backup : 'the uploaded backup' }}. Clubarr saves a copy of the current data first, so this can be undone from the history.</p>
            <p v-if="changes.length">What changes: {{ changes.map(row => `${row.label} ${number(row.now)} → ${number(row.backup)}`).join(', ') }}.</p>
        </ConfirmDialog>
    </AppShell>
</template>
