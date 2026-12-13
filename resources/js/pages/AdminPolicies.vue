<script setup>
import { policyMemberRows, adminNoteRows } from '../../theme/geometry.js';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, ShieldCheck, Trash2, Wrench } from '../../theme/icons.js';
import { computed, reactive, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import SecurityNav from '../components/admin/SecurityNav.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { mark, t } from '../support/i18n.js';
import { ACTION_LABEL, ENFORCEMENT, MODE, WEEKDAYS } from '../support/security.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, policies: Array, catalogue: Object });
const cat = props.catalogue;
const SCOPES = { global: mark('Everyone'), server: mark('One media server'), group: mark('One member group'), membership: mark('Members by membership'), member: mark('One member') };
const SCOPE_LABEL = SCOPES;
const types = computed(() => [...new Set(Object.values(cat.enforcement).flatMap(o => Object.keys(o)))]);
const actionLabel = a => a.label ?? t(ACTION_LABEL[a.key] ?? a.key);
const lines = text => String(text ?? '').split(/[\n,]+/).map(x => x.trim()).filter(Boolean);

function blankRules(rules = {}) {
    const out = {};
    for (const r of cat.rules) {
        const v = rules[r.key];
        out[r.key] = r.type === 'count' ? (v ?? '') : r.type === 'bool' ? (v === undefined || v === null ? '' : v ? '1' : '0')
            : r.type === 'servers' || r.type === 'names' ? [...(v ?? [])] : r.type === 'cidrs' || r.type === 'countries' ? (v ?? []).join('\n')
            : r.type === 'hours' ? { days: [...(v?.days ?? [])], from: v?.from ?? '00:00', to: v?.to ?? '23:59', tz: v?.tz ?? cat.timezone } : v;
    }
    return out;
}
const rules = reactive(blankRules());
const editing = ref(null);
const defaults = () => ({ name: '', enabled: true, mode: 'monitor', dry_run: false, scope: 'global', scope_id: null, scope_value: 'timed', priority: 0, exempt_user_ids: [],
    actions: JSON.parse(JSON.stringify(cat.defaults)) });
const form = useForm(defaults());

function encode() {
    const out = {};
    for (const r of cat.rules) {
        const v = rules[r.key];
        if (r.type === 'count') out[r.key] = v === '' || v === null ? null : Number(v);
        else if (r.type === 'bool') out[r.key] = v === '' ? null : v === '1';
        else if (r.type === 'cidrs') out[r.key] = lines(v);
        else if (r.type === 'countries') out[r.key] = lines(v).map(c => c.toUpperCase());
        else if (r.type === 'hours') out[r.key] = v.days.length ? { days: v.days.map(Number), from: v.from, to: v.to, tz: v.tz ?? cat.timezone } : null;
        else out[r.key] = v;
    }
    return out;
}
function startNew() {
    editing.value = 'new';
    form.defaults(defaults()).reset();
    form.clearErrors();
    Object.assign(rules, blankRules());
}
function edit(p) {
    editing.value = p;
    form.defaults({ name: p.name, enabled: p.enabled, mode: p.mode, dry_run: p.dryRun, scope: p.scope, scope_id: p.scopeId, scope_value: p.scopeValue ?? 'timed', priority: p.priority,
        exempt_user_ids: p.exempt.map(e => e.id), actions: JSON.parse(JSON.stringify(p.actions)) }).reset();
    form.clearErrors();
    Object.assign(rules, blankRules(p.rules));
}
const cancel = () => { editing.value = null; };
function submit() {
    const done = { preserveScroll: true, onSuccess: cancel };
    form.transform(d => ({ ...d, scope_id: ['server', 'group', 'member'].includes(d.scope) ? d.scope_id : null, scope_value: d.scope === 'membership' ? d.scope_value : null, rules: encode() }));
    if (editing.value === 'new') form.post(cat.storeUrl, done);
    else form.put(editing.value.urls.update, done);
}
const addStep = () => form.actions.ladder.push({ at: (form.actions.ladder.at(-1)?.at ?? 0) + 1, do: ['record'] });

const removing = ref(null);
const applying = ref(false);
const post = url => router.post(url, {}, { preserveScroll: true });
const remove = () => { router.delete(removing.value.urls.delete, { preserveScroll: true }); removing.value = null; };
const apply = () => { post(cat.applyLimitsUrl); applying.value = false; };
const ruleErrors = computed(() => Object.entries(form.errors).filter(([k]) => k === 'rules' || k.startsWith('rules.')).map(([, m]) => m));
// "Transcoding allowed: No", "Most streams at the same time: 2": the value, not only the rule's name.
function ruleSummary(key, value) {
    const label = t(cat.rules.find(r => r.key === key)?.label ?? key);
    if (typeof value === 'boolean') return `${label}: ${value ? t('Yes') : t('No')}`;
    if (Array.isArray(value)) return `${label}: ${value.length > 3 ? t(':count items', { count: value.length }) : value.join(', ')}`;
    if (value && typeof value === 'object' && 'from' in value) return `${label}: ${value.from}–${value.to}`;
    return `${label}: ${value}`;
}
</script>

<template>
    <AppShell :title="t('Policies')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Security')" :title="t('Policies')" :description="t('Rules for streams, devices and places, and what Clubarr does when one is broken.')">
                <button type="button" class="cx-btn is-primary" @click="startNew"><Plus data-icon-role="inline" aria-hidden="true" /> {{ t('New policy') }}</button>
            </PageHeader>
            <SecurityNav :urls="urls" active="policies" />
            <Notice />
            <section class="cx-notice is-info policy-notice" :aria-label="t('How enforcement works')">
                <strong>{{ t('How enforcement works') }}</strong>
                <p>{{ t('New policies start in monitor mode: they only watch and record what would have happened. Stopping a stream or changing a limit needs enforce mode. Suspending or revoking needs the global "automatic sanctions" switch, the policy\'s "Allow sanctions", and by default your approval.') }}</p>
                <p v-if="!cat.sanctionsOn">{{ t('Automatic sanctions are off, so no policy can suspend or revoke.') }} <Link :href="urls.securitySettings">{{ t('Security settings') }}</Link></p>
                <p v-else><StatusBadge status="warn" :label="t('Automatic sanctions are on')" /></p>
                <p>{{ t('Silo has no sessions API, so its policies are monitored from history only. Stopping a Plex stream needs Plex Pass.') }}</p>
            </section>

            <Panel v-if="editing" :title="editing === 'new' ? t('New policy') : t('Edit :name', { name: editing.name })" :icon="ShieldCheck">
                <form class="policy-form" @submit.prevent="submit">
                    <div class="cx-form-grid">
                        <label class="cx-field">{{ t('Name') }}<input v-model.trim="form.name" maxlength="100" required><small v-if="form.errors.name" class="cx-error" role="alert">{{ form.errors.name }}</small></label>
                        <label class="cx-field">{{ t('Priority') }}<input v-model.number="form.priority" type="number" min="-1000" max="1000" required><small class="cx-hint">{{ t('Higher wins when two policies cover the same rule at the same level.') }}</small></label>
                        <label class="cx-field">{{ t('Covers') }}
                            <select v-model="form.scope"><option v-for="(label, key) in SCOPES" :key="key" :value="key">{{ t(label) }}</option></select>
                        </label>
                        <label v-if="form.scope === 'server'" class="cx-field">{{ t('Media server') }}
                            <select v-model="form.scope_id" required><option :value="null" disabled>{{ t('Choose') }}</option><option v-for="s in cat.servers" :key="s.id" :value="s.id">{{ s.name }} ({{ s.type }})</option></select>
                        </label>
                        <label v-if="form.scope === 'group'" class="cx-field">{{ t('Member group') }}
                            <select v-model="form.scope_id" required><option :value="null" disabled>{{ t('Choose') }}</option><option v-for="g in cat.groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                        </label>
                        <label v-if="form.scope === 'member'" class="cx-field">{{ t('Member') }}
                            <select v-model="form.scope_id" required><option :value="null" disabled>{{ t('Choose') }}</option><option v-for="m in cat.members" :key="m.id" :value="m.id">{{ m.name }}</option></select>
                        </label>
                        <label v-if="form.scope === 'membership'" class="cx-field">{{ t('Membership') }}
                            <select v-model="form.scope_value"><option value="timed">{{ t('Members with an end date') }}</option><option value="unlimited">{{ t('Members without an end date') }}</option></select>
                        </label>
                        <label class="cx-field">{{ t('Mode') }}
                            <select v-model="form.mode" :disabled="editing === 'new'">
                                <option value="monitor">{{ t('Monitor (only watching)') }}</option><option value="enforce">{{ t('Enforce') }}</option>
                            </select>
                            <small v-if="editing === 'new'" class="cx-hint">{{ t('A new policy is always saved in monitor mode. Switch to enforce in a separate edit.') }}</small>
                        </label>
                    </div>
                    <div class="cx-form-grid">
                        <label class="cx-check"><input v-model="form.enabled" type="checkbox"> {{ t('Turned on') }}</label>
                        <label class="cx-check"><input v-model="form.dry_run" type="checkbox"> {{ t('Dry run (record what would happen, change nothing)') }}</label>
                    </div>

                    <fieldset class="cx-field policy-fieldset">
                        <legend><strong>{{ t('Rules') }}</strong></legend>
                        <p class="cx-hint">{{ t('Leave a rule empty or "not set" to ignore it. At least one rule is needed.') }}</p>
                        <p v-for="m in ruleErrors" :key="m" class="cx-error" role="alert">{{ m }}</p>
                        <div class="cx-form-grid">
                            <template v-for="r in cat.rules" :key="r.key">
                                <label v-if="r.type === 'count'" class="cx-field">{{ t(r.label) }}<input v-model="rules[r.key]" type="number" min="0" max="1000000" inputmode="numeric"></label>
                                <label v-else-if="r.type === 'bool'" class="cx-field">{{ t(r.label) }}
                                    <select v-model="rules[r.key]"><option value="">{{ t('Not set') }}</option><option value="1">{{ t('Allowed') }}</option><option value="0">{{ t('Forbidden') }}</option></select>
                                </label>
                                <fieldset v-else-if="r.type === 'servers'" class="cx-field policy-fieldset">
                                    <legend>{{ t(r.label) }}</legend>
                                    <label v-for="s in cat.servers" :key="s.id" class="cx-check"><input v-model="rules[r.key]" type="checkbox" :value="s.id"> {{ s.name }}</label>
                                </fieldset>
                                <fieldset v-else-if="r.type === 'names'" class="cx-field policy-fieldset">
                                    <legend>{{ t(r.label) }}</legend>
                                    <label v-for="n in [...new Set([...cat.libraries, ...rules[r.key]])]" :key="n" class="cx-check"><input v-model="rules[r.key]" type="checkbox" :value="n"> {{ n }}</label>
                                    <small v-if="!cat.libraries.length" class="cx-hint">{{ t('No libraries seen in playback yet.') }}</small>
                                </fieldset>
                                <label v-else-if="r.type === 'cidrs'" class="cx-field">{{ t(r.label) }}<textarea v-model="rules[r.key]" :rows="adminNoteRows" spellcheck="false" placeholder="192.168.0.0/16" /><small class="cx-hint">{{ t('One per line.') }}</small></label>
                                <label v-else-if="r.type === 'countries'" class="cx-field">{{ t(r.label) }}<textarea v-model="rules[r.key]" :rows="adminNoteRows" spellcheck="false" placeholder="DK" /><small class="cx-hint">{{ t('Two-letter country codes, one per line.') }}</small></label>
                                <fieldset v-else-if="r.type === 'hours'" class="cx-field policy-fieldset">
                                    <legend>{{ t(r.label) }}</legend>
                                    <label v-for="(day, i) in WEEKDAYS" :key="i" class="cx-check"><input v-model="rules[r.key].days" type="checkbox" :value="i"> {{ t(day) }}</label>
                                    <div class="cx-form-grid">
                                        <label class="cx-field">{{ t('From') }}<input v-model="rules[r.key].from" type="time"></label>
                                        <label class="cx-field">{{ t('To') }}<input v-model="rules[r.key].to" type="time"></label>
                                    </div>
                                    <small class="cx-hint">{{ t('Times are in :tz (the container\'s TZ setting).', { tz: rules[r.key].tz ?? cat.timezone }) }}</small>
                                    <small class="cx-hint">{{ t('No day ticked means not set.') }}</small>
                                </fieldset>
                                <p v-else class="cx-hint">{{ r.label }}: {{ t('set by a plugin; kept as it is.') }}</p>
                            </template>
                        </div>
                    </fieldset>

                    <fieldset class="cx-field policy-fieldset">
                        <legend><strong>{{ t('Exempt members') }}</strong></legend>
                        <select v-model="form.exempt_user_ids" multiple :size="policyMemberRows" :aria-label="t('Exempt members')"><option v-for="m in cat.members" :key="m.id" :value="m.id">{{ m.name }}</option></select>
                        <small class="cx-hint">{{ t('Admins are never checked. Hold Ctrl or Cmd to pick several.') }}</small>
                    </fieldset>

                    <fieldset class="cx-field policy-fieldset">
                        <legend><strong>{{ t('What happens') }}</strong></legend>
                        <p class="cx-hint">{{ t('Each step runs when the member has broken this policy that many times in 30 days.') }}</p>
                        <p v-if="form.errors['actions.ladder']" class="cx-error" role="alert">{{ form.errors['actions.ladder'] }}</p>
                        <div v-for="(step, i) in form.actions.ladder" :key="i" class="cx-panel policy-ladder-step">
                            <label class="cx-field policy-threshold">{{ t('From violation number') }}<input v-model.number="step.at" type="number" min="1" max="100" required></label>
                            <div class="cx-form-grid">
                                <label v-for="a in cat.actions" :key="a.key" class="cx-check">
                                    <input v-model="step.do" type="checkbox" :value="a.key"> {{ actionLabel(a) }}
                                    <StatusBadge v-if="a.sanction" status="warn" :label="t('Sanction')" />
                                </label>
                            </div>
                            <button v-if="form.actions.ladder.length > 1" type="button" class="cx-btn is-sm" @click="form.actions.ladder.splice(i, 1)">{{ t('Remove step') }} {{ i + 1 }}</button>
                        </div>
                        <div><button v-if="form.actions.ladder.length < 10" type="button" class="cx-btn is-sm" @click="addStep"><Plus data-icon-role="hint" aria-hidden="true" /> {{ t('Add a step') }}</button></div>
                    </fieldset>
                    <div class="cx-form-grid">
                        <label class="cx-field">{{ t('Grace (minutes)') }}<input v-model.number="form.actions.grace_minutes" type="number" min="0" max="1440" required><small class="cx-hint">{{ t('The problem must last this long before it counts.') }}</small></label>
                        <label class="cx-field">{{ t('Cooldown (minutes)') }}<input v-model.number="form.actions.cooldown_minutes" type="number" min="0" max="10080" required><small class="cx-hint">{{ t('Wait this long before acting on the same member again.') }}</small></label>
                        <label class="cx-field">{{ t('Suspend for (hours)') }}<input v-model.number="form.actions.suspend_hours" type="number" min="1" max="8760" required></label>
                    </div>
                    <div class="cx-notice is-warn policy-notice">
                        <label class="cx-check"><input v-model="form.actions.allow_sanctions" type="checkbox"> <strong>{{ t('Allow sanctions (suspend or revoke)') }}</strong></label>
                        <label class="cx-check"><input v-model="form.actions.approval" type="checkbox"> {{ t('Ask me before a sanction is carried out') }}</label>
                        <small>{{ t('Sanctions also need enforce mode and the global switch in the security settings.') }}</small>
                    </div>
                    <div class="cx-actions">
                        <button class="cx-btn is-primary" :disabled="form.processing">{{ t('Save policy') }}</button>
                        <button type="button" class="cx-btn" @click="cancel">{{ t('Cancel') }}</button>
                    </div>
                </form>
            </Panel>

            <Panel :title="t('Policies')" :icon="ShieldCheck" flush>
                <ul v-if="policies.length" class="cx-list">
                    <li class="policy-row" v-for="p in policies" :key="p.id">
                        <div class="cx-list-main">
                            <strong>{{ p.name }}</strong>
                            <span class="cx-chips">
                                <StatusBadge :status="p.enabled ? 'ok' : 'off'" :label="p.enabled ? t('On') : t('Off')" />
                                <StatusBadge :status="MODE[p.mode]?.[0] ?? 'off'" :label="t(MODE[p.mode]?.[1] ?? p.mode)" />
                                <StatusBadge v-if="p.dryRun" status="info" :label="t('Dry run')" />
                                <StatusBadge v-if="p.actions.allow_sanctions" status="warn" :label="t('Sanctions allowed')" />
                            </span>
                            <small>{{ t(SCOPE_LABEL[p.scope] ?? p.scope) }}<template v-if="p.target">: {{ p.target }}</template> · {{ t('Priority :n', { n: p.priority }) }}</small>
                            <small>{{ p.rules ? Object.entries(p.rules).map(([k, v]) => ruleSummary(k, v)).join(' · ') : '' }}</small>
                            <small v-if="p.exempt.length">{{ t('Exempt: :names', { names: p.exempt.map(e => e.name).join(', ') }) }}</small>
                        </div>
                        <div class="cx-actions">
                            <button type="button" class="cx-btn is-sm" @click="edit(p)"><Pencil data-icon-role="hint" aria-hidden="true" /> {{ t('Edit') }}<span class="sr-only"> {{ p.name }}</span></button>
                            <button type="button" class="cx-btn is-sm" @click="post(p.urls.toggle)">{{ p.enabled ? t('Turn off') : t('Turn on') }}<span class="sr-only"> {{ p.name }}</span></button>
                            <button type="button" class="cx-btn is-sm is-danger" @click="removing = p"><Trash2 data-icon-role="hint" aria-hidden="true" /> {{ t('Delete') }}<span class="sr-only"> {{ p.name }}</span></button>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else :icon="ShieldCheck" :title="t('No policies yet')" :text="t('Without a policy nothing is checked. A new one only watches until you switch it to enforce.')" />
            </Panel>

            <Panel :title="t('What each server type can enforce')" :description="t('Per rule and server type. Never assume a server enforces what its interface cannot.')" :icon="ShieldCheck" flush>
                <div class="cx-table-wrap">
                    <table>
                        <thead><tr><th scope="col">{{ t('Rule') }}</th><th v-for="type in types" :key="type" scope="col">{{ type }}</th></tr></thead>
                        <tbody>
                            <tr v-for="r in cat.rules" :key="r.key">
                                <th scope="row">{{ t(r.label) }}</th>
                                <td v-for="type in types" :key="type"><StatusBadge :status="ENFORCEMENT[cat.enforcement[r.key]?.[type]]?.[0] ?? 'off'" :label="t(ENFORCEMENT[cat.enforcement[r.key]?.[type]]?.[1] ?? 'Monitored only')" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Panel>

            <Panel :title="t('Streaming limits on Jellyfin and Emby')" :icon="Wrench">
                <p>{{ t('Pushes the transcoding, direct stream and bitrate limits of enforcing policies into each member\'s account on Jellyfin and Emby, so the server itself refuses them. Only enforcing policies and only the rules you set are pushed. Removing a rule later does not undo it on the server.') }}</p>
                <button type="button" class="cx-btn" @click="applying = true"><Wrench data-icon-role="inline" aria-hidden="true" /> {{ t('Apply streaming limits to Jellyfin and Emby') }}</button>
            </Panel>
        </div>
        <ConfirmDialog :open="applying" :title="t('Apply streaming limits?')" :confirm-label="t('Apply')" :cancel-label="t('Cancel')" @close="applying = false" @confirm="apply">
            <p>{{ t('This changes members\' accounts on Jellyfin and Emby.') }}</p>
        </ConfirmDialog>
        <ConfirmDialog :open="!!removing" :title="t('Delete this policy?')" :confirm-label="t('Delete')" :cancel-label="t('Cancel')" danger @close="removing = null" @confirm="remove">
            <p>{{ t('The rules stop applying. History is kept.') }}</p>
        </ConfirmDialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminPolicies.css"></style>
