<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Check, KeyRound, Lock, Minus, Pencil, Plus, Trash2, Users } from '../../theme/icons.js';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, canEdit: Boolean, permissions: Array, roles: Array });
const editing = ref(null); // a role, or {} for a new one
const removing = ref(null);
const form = useForm({ name: '', description: '', permissions: [] });
const remove = useForm({});
const allKeys = computed(() => props.permissions.flatMap(g => g.items.map(i => i.key)));

function edit(role) {
    editing.value = role ?? {};
    form.clearErrors();
    form.name = role?.name ?? '';
    form.description = role?.description ?? '';
    form.permissions = [...(role?.permissions ?? [])];
}
function copy(role) {
    edit(null);
    form.name = `${role.name} (copy)`.slice(0, 60);
    form.permissions = [...role.permissions];
}
function save() {
    form.post(editing.value?.updateUrl ?? props.urls.saveRole, { preserveScroll: true, onSuccess: () => { editing.value = null; } });
}
function toggleGroup(group, on) {
    const keys = group.items.map(i => i.key);
    form.permissions = on ? [...new Set([...form.permissions, ...keys])] : form.permissions.filter(k => !keys.includes(k));
}
function confirmRemove() {
    remove.delete(removing.value.removeUrl, { preserveScroll: true, onFinish: () => { removing.value = null; } });
}
const shortName = name => name.replace(/\s*\(.*\)$/, '');
const inBrackets = name => name.match(/\((.*)\)$/)?.[1];
const groupState = group => {
    const n = group.items.filter(i => form.permissions.includes(i.key)).length;
    return n === 0 ? 'none' : n === group.items.length ? 'all' : 'some';
};
</script>

<template>
    <AppShell title="Roles" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader eyebrow="People" title="Roles & permissions" description="What each staff role may see and do. The server checks every request against these, whatever the screen shows.">
            <Link class="cx-btn" :href="urls.staff"><Users data-icon-role="action" /> Staff members</Link>
            <button v-if="canEdit" type="button" class="cx-btn is-primary" @click="edit(null)"><Plus data-icon-role="action" /> New role</button>
        </PageHeader>
        <Notice />
        <p v-if="remove.errors.role" class="cx-notice is-fail" role="alert">{{ remove.errors.role }}</p>

        <div class="cx-grid cx-grid-3">
            <article v-for="role in roles" :key="role.key" class="cx-panel role-card">
                <div class="cx-panel-head">
                    <h2><component :is="role.builtIn ? Lock : KeyRound" data-icon-role="action" aria-hidden="true" />{{ shortName(role.name) }}</h2>
                    <span class="cx-status">{{ role.holders }} {{ role.holders === 1 ? 'person' : 'people' }}</span>
                </div>
                <div class="cx-panel-body role-card-content">
                    <p class="cx-hint">{{ role.description ?? (inBrackets(role.name) ? `${inBrackets(role.name).replace(/^\w/, c => c.toUpperCase())}. ` : '') }}{{ role.builtIn && role.key !== 'admin' ? 'Built in, can not be changed.' : (!role.builtIn && !role.description ? 'Custom role.' : '') }}</p>
                    <p class="role-permission-count">{{ role.permissions.length === allKeys.length ? 'Every permission' : `${role.permissions.length} of ${allKeys.length} permissions` }}</p>
                </div>
                <footer v-if="canEdit && role.key !== 'admin'" class="cx-panel-foot cx-actions">
                    <template v-if="!role.builtIn">
                        <button type="button" class="cx-btn is-sm" @click="edit(role)"><Pencil data-icon-role="hint" /> Edit</button>
                        <button type="button" class="cx-btn is-sm is-ghost" :aria-label="`Remove ${role.name}`" @click="removing = role"><Trash2 data-icon-role="hint" /></button>
                    </template>
                    <button v-else type="button" class="cx-btn is-sm" @click="copy(role)"><Plus data-icon-role="hint" /> Start a role from this</button>
                </footer>
            </article>
        </div>

        <Panel title="Permission matrix" :icon="KeyRound" description="A tick means the role has the permission" flush>
            <div class="cx-table-wrap" role="region" tabindex="0" aria-label="Role permissions">
                <table>
                    <thead>
                        <tr><th scope="col">Permission</th><th class="role-matrix-value" v-for="role in roles" :key="role.key" scope="col" :title="role.name">{{ shortName(role.name) }}</th></tr>
                    </thead>
                    <tbody>
                        <template v-for="group in permissions" :key="group.group">
                            <tr><th class="role-matrix-group" :colspan="roles.length + 1" scope="colgroup">{{ group.group }}</th></tr>
                            <tr v-for="item in group.items" :key="item.key">
                                <td class="role-matrix-label">{{ item.label }}</td>
                                <td class="role-matrix-value" v-for="role in roles" :key="role.key">
                                    <Check class="role-permission-yes" v-if="role.permissions.includes(item.key)" data-icon-role="action" aria-label="Yes" />
                                    <Minus class="role-permission-no" v-else data-icon-role="hint" aria-label="No" />
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <template #footer>Only full admins manage admins, roles and API keys. Moderators keep exactly what they could do before roles existed.</template>
        </Panel>

        <ConfirmDialog class="role-editor" :open="!!editing" :title="editing?.id ? `Edit ${editing.name}` : 'New role'" confirm-label="Save role" :busy="form.processing"
            @close="editing = null" @confirm="save">
            <label class="cx-field">Name <input v-model="form.name" type="text" maxlength="60" required></label>
            <label class="cx-field">Description (optional) <input v-model="form.description" type="text" maxlength="255"></label>
            <fieldset class="role-permission-group" v-for="group in permissions" :key="group.group">
                <legend class="role-permission-legend">
                    <label class="cx-check role-group-choice">
                        <input type="checkbox" :checked="groupState(group) === 'all'" :indeterminate="groupState(group) === 'some'" @change="toggleGroup(group, $event.target.checked)">
                        {{ group.group }}
                    </label>
                </legend>
                <div class="cx-form-grid role-choice-grid">
                    <label v-for="item in group.items" :key="item.key" class="cx-check role-choice">
                        <input v-model="form.permissions" type="checkbox" :value="item.key"> {{ item.label }}
                    </label>
                </div>
            </fieldset>
            <ul v-if="form.hasErrors" class="cx-error" role="alert"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul>
        </ConfirmDialog>

        <ConfirmDialog :open="!!removing" danger :busy="remove.processing" :title="`Remove ${removing?.name}?`" confirm-label="Remove role"
            @close="removing = null" @confirm="confirmRemove">
            <p v-if="removing?.holders">{{ removing.holders }} staff member(s) still have this role. Give them another role first.</p>
            <p v-else>Nobody has this role. Removing it can not be undone.</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminRoles.css"></style>
