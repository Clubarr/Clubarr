<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Panel from './admin/Panel.vue';
import EmptyState from './admin/EmptyState.vue';

const props = defineProps({ backup: Object });
const page = usePage();
const busy = ref(false);
const report = ref('');
const password = ref('');
const confirmation = ref('');
const restore = useForm({ source: 'automatic', backup: '', file: null, password: '', understood: false });

async function download() {
    busy.value = true;
    report.value = '';
    try {
        const response = await fetch(props.backup.downloadUrl, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.csrfToken },
            body: JSON.stringify({ password: password.value, password_confirmation: confirmation.value }),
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
        password.value = confirmation.value = '';
    } catch (error) {
        report.value = error.message;
    } finally {
        busy.value = false;
    }
}

function create() {
    router.post(props.backup.createUrl, {}, {
        preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; },
    });
}
</script>

<template>
    <Panel v-if="!backup" title="Backups"><EmptyState title="SQLite backups only" text="Backups here are available for the built-in SQLite database." /></Panel>
    <template v-else>
        <Panel title="Download an encrypted backup" description="The file contains the database and encryption key, protected by your password. Store the file and password separately.">
            <form class="cx-settings-fields" @submit.prevent="download">
                <label class="cx-field">Backup password <input v-model="password" type="password" autocomplete="new-password" required minlength="10" maxlength="200"></label>
                <label class="cx-field">Repeat password <input v-model="confirmation" type="password" autocomplete="new-password" required minlength="10" maxlength="200"></label>
                <p v-if="report" class="errors" role="alert">{{ report }}</p>
                <button class="cx-btn is-primary" :disabled="busy || restore.processing">Download backup</button>
            </form>
        </Panel>
        <Panel title="Automatic backups" :description="`Clubarr makes a backup each night and keeps the ${backup.keep} newest copies.`">
            <ul v-if="backup.files.length" class="lines">
                <li v-for="file in backup.files" :key="file.name"><span>{{ file.name }}</span><span class="cx-hint">{{ file.date }} · {{ file.size }}</span></li>
            </ul>
            <p v-else class="cx-hint">No backups yet.</p>
            <button type="button" class="cx-btn" :disabled="busy || restore.processing" @click="create">Make a backup now</button>
        </Panel>
        <Panel title="Restore a backup"><form class="cx-settings-fields" @submit.prevent="restore.post(backup.restoreUrl, { forceFormData: true, preserveScroll: true })">
                <p class="cx-notice is-warn">Restoring replaces the database and signs everyone out. Clubarr makes a copy of the current data first.</p>
                <label class="cx-field">Source
                    <select v-model="restore.source" @change="restore.reset('file', 'backup', 'password', 'understood'); restore.clearErrors()">
                        <option value="automatic">Automatic backup</option><option value="file">Upload a backup file</option>
                    </select>
                </label>
                <label class="cx-field" v-if="restore.source === 'automatic'">Backup
                    <select v-model="restore.backup" required>
                        <option value="">Choose a backup</option><option v-for="file in backup.files" :key="file.name">{{ file.name }}</option>
                    </select>
                </label>
                <template v-else>
                    <label class="cx-field">Backup file <input type="file" accept=".clubarr" required @change="restore.file = $event.target.files[0] ?? null"></label>
                    <label class="cx-field">Backup password <input v-model="restore.password" type="password" autocomplete="off" required maxlength="200"></label>
                </template>
                <label class="cx-check"><input v-model="restore.understood" type="checkbox" required> I understand that this replaces the database and signs everyone out.</label>
                <ul v-if="restore.hasErrors" class="errors" role="alert"><li v-for="(error, key) in restore.errors" :key="key">{{ error }}</li></ul>
                <button class="cx-btn" :disabled="!restore.understood || busy || restore.processing">Restore backup</button>
            </form>
        </Panel>
    </template>
</template>
